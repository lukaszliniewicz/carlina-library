<?php

define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_PLUGIN_DIR', dirname( __DIR__ ) . '/free-library/' );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'AUTH_KEY', 'test-auth-key' );
define( 'SECURE_AUTH_KEY', 'test-secure-auth-key' );

class WP_Error {
    private $code;
    private $message;
    private $data;
    public function __construct( $code, $message, $data = array() ) { $this->code = $code; $this->message = $message; $this->data = $data; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}
class WP_REST_Request {
    private $params = array();
    public function __construct( $method = 'POST', $route = '' ) { unset( $method, $route ); }
    public function set_param( $key, $value ) { $this->params[ $key ] = $value; }
    public function get_params() { return $this->params; }
}
class WP_REST_Response {
    private $data;
    public function __construct( $data, $status = 200 ) { unset( $status ); $this->data = $data; }
    public function get_data() { return $this->data; }
}

function is_wp_error( $value ) { return $value instanceof WP_Error; }
function get_option( $name, $fallback = false ) { return $fallback; }
function get_current_user_id() { if ( ! empty( $GLOBALS['mcp_private_actor_throws'] ) ) throw new RuntimeException( 'Synthetic principal failure.' ); return $GLOBALS['mcp_private_actor'] ?? 8; }
function free_library_is_editor_or_admin() { return $GLOBALS['mcp_private_admin'] ?? false; }
function free_library_can_user_access_item( $item, $operation = 'view', $share = '' ) {
    unset( $item, $operation, $share );
    if ( ! empty( $GLOBALS['mcp_private_candidate_policy_throws'] ) ) throw new RuntimeException( 'Synthetic item policy failure.' );
    return $GLOBALS['mcp_private_candidate_access'] ?? false;
}
function sanitize_file_name( $value ) { return preg_replace( '/[^A-Za-z0-9._-]/', '-', (string) $value ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function current_time( $type, $gmt = false ) { unset( $type, $gmt ); return '2026-08-31 12:00:00'; }
function apply_filters( $hook, $value ) { return 'free_library_max_gdrive_processing_bytes' === $hook && isset( $GLOBALS['mcp_private_processing_limit'] ) ? $GLOBALS['mcp_private_processing_limit'] : $value; }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function free_library_should_encrypt( $mime, $size, $filename ) { unset( $mime, $size, $filename ); return ! empty( $GLOBALS['mcp_private_encryption_ready'] ); }

/** Minimal Drive availability boundary for the private import fixture. */
class Free_Library_Google_Drive_API {
	/** Return the fixture instance. */
	public static function instance() { return new self(); }
	/** Report the fixture authorization state. */
	public function is_authorized() { return $GLOBALS['mcp_private_drive_authorized'] ?? true; }
}

class MCP_Private_PDF_Fake_WPDB {
    public $prefix = 'wp_';
    public $last_error = '';
    public $insert_id = 0;
    public $versions = array();
    public $items = array();
    public $authors = array( 1 => array( 'id' => 1, 'name' => 'Author' ) );
    public $relationships = array();
    public $lock_calls = 0;
    public $release_calls = 0;
    public $update_calls = 0;
    public $fail_metadata_update = false;
	/**
	 * Query pattern that triggers a synthetic database diagnostic.
	 *
	 * @var string
	 */
	public $diagnostic_query_pattern = '';
	/**
	 * Number of injected query diagnostics.
	 *
	 * @var int
	 */
	public $diagnostic_query_hits = 0;
	/**
	 * Whether to override operation-row query results.
	 *
	 * @var bool
	 */
	public $operation_rows_fault_enabled = false;
	/**
	 * Configured operation-row query result.
	 *
	 * @var mixed
	 */
	public $operation_rows_fault_result = null;
	/**
	 * Number of overridden operation-row queries.
	 *
	 * @var int
	 */
	public $operation_rows_fault_hits = 0;
	/**
	 * Whether to set a diagnostic for the overridden query.
	 *
	 * @var bool
	 */
	public $operation_rows_fault_diagnostic = false;
	/**
	 * Whether to override a selected collision-query result.
	 *
	 * @var bool
	 */
	public $collision_rows_fault_enabled = false;
	/**
	 * Query fragment that selects a collision-query override.
	 *
	 * @var string
	 */
	public $collision_rows_fault_pattern = '';
	/**
	 * Configured collision-query result.
	 *
	 * @var mixed
	 */
	public $collision_rows_fault_result = null;
	/**
	 * Number of overridden collision queries.
	 *
	 * @var int
	 */
	public $collision_rows_fault_hits = 0;
	/**
	 * Whether to set a diagnostic for an overridden collision query.
	 *
	 * @var bool
	 */
	public $collision_rows_fault_diagnostic = false;
	/**
	 * Number of source-metadata version collision queries.
	 *
	 * @var int
	 */
	public $version_collision_query_hits = 0;
	/**
	 * Whether to override one selected single-row read.
	 *
	 * @var bool
	 */
	public $single_row_fault_enabled = false;
	/**
	 * Query fragment that selects a single-row override.
	 *
	 * @var string
	 */
	public $single_row_fault_pattern = '';
	/**
	 * How the selected single-row read is changed.
	 *
	 * @var string
	 */
	public $single_row_fault_mode = 'replace';
	/**
	 * Replacement result for the selected single-row read.
	 *
	 * @var mixed
	 */
	public $single_row_fault_result = null;
	/**
	 * Whether to attach one diagnostic to the selected single-row read.
	 *
	 * @var bool
	 */
	public $single_row_fault_diagnostic = false;
	/**
	 * Number of selected single-row reads.
	 *
	 * @var int
	 */
	public $single_row_fault_hits = 0;
	/**
	 * Stored item snapshot at the selected single-row read.
	 *
	 * @var array
	 */
	public $observed_items = array();
	/**
	 * Stored version snapshot at the selected single-row read.
	 *
	 * @var array
	 */
	public $observed_versions = array();
	/**
	 * Stored update count at the selected single-row read.
	 *
	 * @var int
	 */
	public $observed_update_calls = 0;

    public function prepare( $query, ...$args ) {
        foreach ( $args as $arg ) {
            $quoted = is_int( $arg ) || ( is_string( $arg ) && ctype_digit( $arg ) && false === strpos( $query, '%s' ) ) ? (string) (int) $arg : "'" . addslashes( (string) $arg ) . "'";
            $query = preg_replace( '/%[sd]/', $quoted, $query, 1 );
        }
        return $query;
    }

    public function get_var( $query ) {
        if ( false !== strpos( $query, 'GET_LOCK' ) ) { $this->lock_calls++; return '1'; }
        if ( false !== strpos( $query, 'RELEASE_LOCK' ) ) { $this->release_calls++; return '1'; }
        if ( preg_match( '/SELECT id FROM .*authors.*WHERE id = (\d+)/i', $query, $m ) ) return isset( $this->authors[ (int) $m[1] ] ) ? (int) $m[1] : null;
        return null;
    }

    public function get_row( $query ) {
		$row = null;
        if ( preg_match( '/FROM .*item_versions WHERE id = (\d+)/i', $query, $m ) ) {
			$row = isset( $this->versions[ (int) $m[1] ] ) ? (object) $this->versions[ (int) $m[1] ] : null;
		} elseif ( preg_match( '/FROM .*items WHERE id = (\d+)/i', $query, $m ) ) {
			$row = isset( $this->items[ (int) $m[1] ] ) ? (object) $this->items[ (int) $m[1] ] : null;
		}
		if ( $this->single_row_fault_enabled && '' !== $this->single_row_fault_pattern && false !== strpos( $query, $this->single_row_fault_pattern ) ) {
			++$this->single_row_fault_hits;
			$this->observed_items        = $this->items;
			$this->observed_versions     = $this->versions;
			$this->observed_update_calls = $this->update_calls;
			if ( $this->single_row_fault_diagnostic ) {
				$this->last_error = 'Synthetic private PDF single-row diagnostic.';
			}
			if ( 'replace' === $this->single_row_fault_mode ) {
				return $this->single_row_fault_result;
			}
			if ( is_object( $row ) ) {
				$row = clone $row;
				if ( 'wrong_id' === $this->single_row_fault_mode ) {
					$row->id = (int) $row->id + 1;
				} elseif ( 'canonical_id' === $this->single_row_fault_mode ) {
					$row->id = (string) $row->id;
				}
			}
        }
		return $row;
    }

    public function get_results( $query, $output = null ) {
        unset( $output );
		if ( false !== strpos( $query, 'SELECT id, source_metadata, source_hash' ) ) {
			++$this->version_collision_query_hits;
		}
		if ( $this->collision_rows_fault_enabled && '' !== $this->collision_rows_fault_pattern && false !== strpos( $query, $this->collision_rows_fault_pattern ) ) {
			++$this->collision_rows_fault_hits;
			if ( $this->collision_rows_fault_diagnostic ) {
				$this->last_error = 'Synthetic private PDF collision-row diagnostic.';
			}
			if ( is_array( $this->collision_rows_fault_result ) && preg_match( '/\bLIMIT\s+(\d+)\s*$/i', $query, $query_limit ) ) {
				return array_slice( $this->collision_rows_fault_result, 0, (int) $query_limit[1], true );
			}
			return $this->collision_rows_fault_result;
		}
        if ( false !== strpos( $query, 'SELECT DISTINCT i.*' ) && false !== strpos( $query, 'item_author_relationships' ) ) {
			if ( '' !== $this->diagnostic_query_pattern && false !== strpos( $query, $this->diagnostic_query_pattern ) ) {
				++$this->diagnostic_query_hits;
				$this->last_error = 'Synthetic private PDF collision query diagnostic.';
				return array();
			}
            $rows = array();
            foreach ( $this->relationships as $relationship ) {
                $item_id = (int) ( $relationship['item_id'] ?? 0 );
                if ( isset( $this->items[ $item_id ] ) ) $rows[ $item_id ] = (object) $this->items[ $item_id ];
            }
            return array_values( $rows );
        }
        if ( false !== strpos( $query, 'SELECT r.author_id' ) && preg_match( '/r\.item_id IN \(([0-9,]+)\)/i', $query, $item ) ) {
            $requested = array_map( 'intval', explode( ',', $item[1] ) );
            $rows = array();
            foreach ( $this->relationships as $relationship ) {
                if ( ! in_array( (int) ( $relationship['item_id'] ?? 0 ), $requested, true ) ) continue;
                $author_id = (int) ( $relationship['author_id'] ?? 0 );
                $display_name = (string) ( $relationship['display_name'] ?? '' );
                $name = '' !== $display_name ? $display_name : (string) ( $this->authors[ $author_id ]['name'] ?? '' );
                $rows[] = (object) array( 'author_id' => $author_id, 'item_id' => (int) $relationship['item_id'], 'effective_name' => $name );
            }
            return $rows;
        }
        if ( false !== strpos( $query, 'item_versions' ) && false !== strpos( $query, 'source_metadata LIKE' ) ) {
			if ( $this->operation_rows_fault_enabled ) {
				++$this->operation_rows_fault_hits;
				if ( $this->operation_rows_fault_diagnostic ) {
					$this->last_error = 'Synthetic private PDF operation lookup diagnostic.';
				}
				return $this->operation_rows_fault_result;
			}
            preg_match( '/author_id = (\d+)/i', $query, $owner );
            preg_match( "/source_metadata LIKE '([^']+)'/i", $query, $marker );
            $needle = isset( $marker[1] ) ? trim( stripslashes( $marker[1] ), '%' ) : '';
            $rows = array();
            foreach ( $this->versions as $row ) {
                if ( (int) ( $owner[1] ?? 0 ) === (int) ( $row['author_id'] ?? 0 ) && '' !== $needle && false !== strpos( (string) ( $row['source_metadata'] ?? '' ), $needle ) ) $rows[] = (object) $row;
            }
            return array_slice( $rows, 0, 2 );
        }
        if ( false !== strpos( $query, 'items' ) && false !== strpos( $query, 'extra_data LIKE' ) ) {
            preg_match( '/author_id = (\d+)/i', $query, $owner );
            preg_match( "/extra_data LIKE '([^']+)'/i", $query, $marker );
            $needle = isset( $marker[1] ) ? trim( stripslashes( $marker[1] ), '%' ) : '';
            $rows = array();
            foreach ( $this->items as $row ) if ( (int) ( $owner[1] ?? 0 ) === (int) ( $row['author_id'] ?? 0 ) && '' !== $needle && false !== strpos( (string) ( $row['extra_data'] ?? '' ), $needle ) ) $rows[] = (object) $row;
            return array_slice( $rows, 0, 2 );
        }
        if ( false !== strpos( $query, 'item_versions' ) && preg_match( '/item_id IN \(([0-9,]+)\)/i', $query, $ids ) ) {
            $requested = array_map( 'intval', explode( ',', $ids[1] ) );
            $rows = array();
            foreach ( $this->versions as $row ) if ( in_array( (int) ( $row['item_id'] ?? 0 ), $requested, true ) ) $rows[] = (object) $row;
            return $rows;
        }
        if ( false !== strpos( $query, 'item_versions' ) && false !== strpos( $query, 'item_id =' ) ) {
            preg_match( '/item_id = (\d+)/i', $query, $id );
            $rows = array();
            foreach ( $this->versions as $row ) if ( (int) ( $row['item_id'] ?? 0 ) === (int) ( $id[1] ?? 0 ) ) $rows[] = (object) $row;
            return $rows;
        }
        if ( false !== strpos( $query, 'items' ) && false === strpos( $query, 'JOIN' ) ) {
            preg_match( "/LOWER\(i\.title\) = LOWER\('([^']*)'\)/i", $query, $title );
            preg_match( "/i\.slug = '([^']*)'/i", $query, $slug );
            preg_match( "/UPPER\(i\.identifier_1\) LIKE '([^']*)'/i", $query, $isbn_like );
            $wanted_isbn = isset( $isbn_like[1] ) ? str_replace( '%', '', stripslashes( $isbn_like[1] ) ) : '';
            $rows = array();
            foreach ( $this->items as $row ) {
                $title_match = isset( $title[1] ) && strtolower( (string) $row['title'] ) === strtolower( stripslashes( $title[1] ) );
                $slug_match = isset( $slug[1] ) && (string) $row['slug'] === stripslashes( $slug[1] );
                $row_isbn = preg_replace( '/[^0-9X]/', '', strtoupper( (string) $row['identifier_1'] ) );
                $isbn_match = '' !== $wanted_isbn && false !== strpos( $row_isbn, $wanted_isbn );
                if ( $title_match || $slug_match || $isbn_match ) $rows[] = (object) $row;
            }
            return $rows;
        }
        return array();
    }

    public function get_col( $query ) {
        if ( preg_match( '/item_id = (\d+)/i', $query, $id ) ) {
            $result = array();
            foreach ( $this->versions as $row ) if ( (int) ( $row['item_id'] ?? 0 ) === (int) $id[1] && isset( $row['author_id'] ) && false !== strpos( $query, 'author_id' ) ) $result[] = $row['author_id'];
            return $result;
        }
        return array();
    }

    public function update( $table, $data, $where ) {
        $this->update_calls++;
        if ( $this->fail_metadata_update && isset( $data['source_metadata'] ) ) return false;
        if ( false !== strpos( $table, 'item_versions' ) ) {
            $id = (int) ( $where['id'] ?? 0 );
            if ( ! isset( $this->versions[ $id ] ) ) return false;
            foreach ( $where as $key => $value ) if ( (string) ( $this->versions[ $id ][ $key ] ?? '' ) !== (string) $value ) return 0;
            $this->versions[ $id ] = array_merge( $this->versions[ $id ], $data );
            return 1;
        }
        if ( false !== strpos( $table, 'items' ) ) {
            $id = (int) ( $where['id'] ?? 0 );
            if ( ! isset( $this->items[ $id ] ) ) return false;
            $this->items[ $id ] = array_merge( $this->items[ $id ], $data );
            return 1;
        }
        return 0;
    }

    public function add_version( array $row ) { $this->insert_id = count( $this->versions ) + 1; $row['id'] = $this->insert_id; $this->versions[ $this->insert_id ] = $row; return $this->insert_id; }
}

class MCP_Private_PDF_Fake_Uploads {
    public $stage_calls = 0;
    public $privacy_checks = 0;
    public $privacy_result = true;
    public $privacy_provider_ids = array();
    public $process_calls = 0;
    public $process_auto_select_cover = array();
    public $processed_provider_id = 'drive-processed';
    public $response_provider_id = null;
    public $replace_source_value = true;
    public $omit_processed_provider_id = false;
    public function get_private_pdf_upload_url( $request ) {
        $this->stage_calls++;
        $params = $request->get_params();
        $id = $GLOBALS['wpdb']->add_version( array( 'item_id' => 0, 'author_id' => 8, 'file_type' => 'pdf', 'source_type' => 'google_drive', 'source_value' => 'drive-1', 'is_encrypted' => 0, 'provider_managed' => 1, 'readiness_status' => 'pending', 'original_filename' => $params['file_name'], 'source_metadata' => '{}' ) );
        return new WP_REST_Response( array( 'upload_url' => 'https://upload.invalid/private-token', 'gdrive_id' => 'drive-1', 'staged_file_id' => $id, 'id' => $id ), 200 );
    }
    public function verify_private_pdf_stage( $provider_id ) {
        $this->privacy_checks++;
        $this->privacy_provider_ids[] = $provider_id;
        return $this->privacy_result;
    }
    public function process_gdrive_file( $request ) {
        $this->process_calls++;
        $params = $request->get_params();
        $this->process_auto_select_cover[] = $params['auto_select_cover'] ?? null;
        $id = (int) $params['staged_file_id'];
        $row = $GLOBALS['wpdb']->versions[ $id ];
        $metadata = json_decode( (string) $row['source_metadata'], true );
        $processed_provider_id = (string) $this->processed_provider_id;
        $GLOBALS['wpdb']->versions[ $id ]['readiness_status'] = 'ready';
        $GLOBALS['wpdb']->versions[ $id ]['is_encrypted'] = 1;
        if ( $this->replace_source_value ) $GLOBALS['wpdb']->versions[ $id ]['source_value'] = $processed_provider_id;
        $processed_metadata = array( 'upload_state' => 'ready', 'provider' => 'google_drive', 'detected_pdf_features' => array( 'jbig2', 'jpeg2000_jpx' ), 'mcp_private_import' => $metadata['mcp_private_import'] );
        if ( ! empty( $params['auto_select_cover'] ) ) $processed_metadata['staged_preview_path'] = 'free-library/temp/u8-AbCdEf123456-pdf-cover.jpg';
        $GLOBALS['wpdb']->versions[ $id ]['source_metadata'] = json_encode( $processed_metadata );
        $response = array( 'staged_file_id' => $id );
        if ( ! $this->omit_processed_provider_id ) $response['gdrive_file_id'] = null !== $this->response_provider_id ? (string) $this->response_provider_id : $processed_provider_id;
        return new WP_REST_Response( $response, 200 );
    }
}
class MCP_Private_PDF_Fake_Media {
    public $cancel_calls = 0;
    public function cancel_staged_upload( $id, $actor, $editor ) { unset( $id, $actor, $editor ); $this->cancel_calls++; return true; }
}
/** Model only the private import writer calls and their trusted arguments. */
class MCP_Private_PDF_Fake_Writer {
	/**
	 * Creation calls.
	 *
	 * @var int
	 */
	public $create_calls = 0;
	/**
	 * Update calls.
	 *
	 * @var int
	 */
	public $update_calls = 0;
	/**
	 * Creation payloads.
	 *
	 * @var array
	 */
	public $create_payloads = array();
	/**
	 * Update payloads.
	 *
	 * @var array
	 */
	public $update_payloads = array();
	/**
	 * Trusted creation arguments independent of payload.
	 *
	 * @var array
	 */
	public $create_server_options = array();
	/**
	 * Trusted update arguments independent of payload.
	 *
	 * @var array
	 */
	public $update_server_options = array();
	/**
	 * One peer link change after creation.
	 *
	 * @var callable|null
	 */
	public $after_create = null;
	/**
	 * Model the writer default and trusted link-suppression option.
	 *
	 * @param array $payload Item payload.
	 * @param mixed $internal_context Trusted context.
	 * @param bool  $allow_secret_links Permit default link generation.
	 * @return int Created item ID.
	 */
	public function create_item( $payload, $internal_context = null, bool $allow_secret_links = true ) {
		$this->create_server_options[] = array( $internal_context, $allow_secret_links );
		++$this->create_calls;
		$this->create_payloads[]       = $payload;
		$id                            = count( $GLOBALS['wpdb']->items ) + 10;
		$GLOBALS['wpdb']->items[ $id ] = array(
			'id'               => $id,
			'author_id'        => 8,
			'title'            => $payload['title'],
			'slug'             => 'title',
			'identifier_1'     => $payload['identifier_1'],
			'status'           => 'publish',
			'visibility'       => 'private',
			'content_revision' => 1,
			'thumbnail_path'   => ! empty( $payload['thumbnail_path'] ) ? 'protected-local://items/item_' . $id . '/cover.jpg' : '',
			'extra_data'       => wp_json_encode( $payload['extra_data'] ),
			'sharing_token'    => $allow_secret_links ? 'generated-private-link' : null,
		);
		$version_id                    = (int) $payload['versions'][0]['id'];
		$GLOBALS['wpdb']->versions[ $version_id ]['item_id'] = $id;
        $GLOBALS['wpdb']->versions[ $version_id ]['version_role'] = $payload['versions'][0]['version_role'];
		if ( null !== $this->after_create ) {
			$after_create       = $this->after_create;
			$this->after_create = null;
			$after_create( $id );
		}
		return $id;
	}
	/**
	 * Model cover updates without rewriting an existing link.
	 *
	 * @param int   $id Existing item ID.
	 * @param array $payload Item payload.
	 * @param mixed $internal_context Trusted context.
	 * @param bool  $allow_secret_links Permit ordinary link preservation.
	 * @return int Existing item ID.
	 */
	public function update_item( $id, $payload, $internal_context = null, bool $allow_secret_links = true ) {
		$this->update_server_options[] = array( $internal_context, $allow_secret_links );
		++$this->update_calls;
		$this->update_payloads[] = $payload;
		if ( isset( $GLOBALS['wpdb']->items[ $id ] ) && ! empty( $payload['thumbnail_path'] ) ) {
			$GLOBALS['wpdb']->items[ $id ]['thumbnail_path'] = 'protected-local://items/item_' . $id . '/cover.jpg';
		}
		return $id;
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-database.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-mcp-private-pdf-import-service.php';

function mcp_private_assert( $condition, $message ) { if ( ! $condition ) { fwrite( STDERR, "FAIL: {$message}\n" ); exit( 1 ); } }
/** Reset the fixture database and encryption readiness.
 *
 * @param mixed $database Optional replacement database handle.
 */
function mcp_private_reset( $database = null ) {
	$GLOBALS['wpdb'] = func_num_args() ? $database : new MCP_Private_PDF_Fake_WPDB();

	$GLOBALS['mcp_private_encryption_ready'] = true;
	$GLOBALS['mcp_private_drive_authorized'] = true;
	$GLOBALS['mcp_private_admin'] = true;
}
function mcp_private_args( $action = 'preflight' ) {
    $args = array( 'action' => $action, 'idempotency_key' => 'private-pdf-import-0001' );
    if ( in_array( $action, array( 'preflight', 'stage', 'finalize' ), true ) ) {
        $args['item'] = array( 'title' => 'A Private PDF', 'language_code' => 'en', 'authors' => array( array( 'name' => 'Author' ) ) );
        $args['file'] = array( 'file_name' => 'private.pdf', 'mime_type' => 'application/pdf', 'file_size' => 42 );
    }
    return $args;
}

mcp_private_reset();
$bounded_uploads = new MCP_Private_PDF_Fake_Uploads();
$bounded_service = new Free_Library_MCP_Private_PDF_Import_Service( $bounded_uploads, new MCP_Private_PDF_Fake_Writer(), new MCP_Private_PDF_Fake_Media() );
foreach ( array( 128 * 1024 * 1024, 64 ) as $processing_limit ) {
	$GLOBALS['mcp_private_processing_limit'] = $processing_limit;
	$too_large = mcp_private_args();
	$too_large['file']['file_size'] = $processing_limit + 1;
	$bounded_result = $bounded_service->execute( $too_large );
	mcp_private_assert( is_wp_error( $bounded_result ) && 'mcp_private_import_file_size_exceeded' === $bounded_result->get_error_code() && 413 === $bounded_result->get_error_data()['status'] && $processing_limit === $bounded_result->get_error_data()['maximum_bytes'], 'Private PDF preflight uses the actual processing ceiling.' );
	mcp_private_assert( 0 === $bounded_uploads->stage_calls && 0 === $GLOBALS['wpdb']->update_calls && array() === $GLOBALS['wpdb']->versions, 'Oversized private PDF refuses before stage/provider/database effects.' );
}
unset( $GLOBALS['mcp_private_processing_limit'] );

$single_stage_fault_cases = array(
	'wrong row ID'         => array(
		'mode'       => 'wrong_id',
		'result'     => null,
		'diagnostic' => false,
	),
	'false result'         => array(
		'mode'       => 'replace',
		'result'     => false,
		'diagnostic' => false,
	),
	'clean NULL'           => array(
		'mode'       => 'replace',
		'result'     => null,
		'diagnostic' => false,
	),
	'NULL with diagnostic' => array(
		'mode'       => 'replace',
		'result'     => null,
		'diagnostic' => true,
	),
	'truthy scalar'        => array(
		'mode'       => 'replace',
		'result'     => 'synthetic-row-marker',
		'diagnostic' => false,
	),
	'empty array'          => array(
		'mode'       => 'replace',
		'result'     => array(),
		'diagnostic' => false,
	),
);
foreach ( $single_stage_fault_cases as $single_stage_fault_label => $single_stage_fault ) {
	mcp_private_reset();
	$single_stage_uploads = new MCP_Private_PDF_Fake_Uploads();
	$single_stage_writer  = new MCP_Private_PDF_Fake_Writer();
	$single_stage_media   = new MCP_Private_PDF_Fake_Media();
	$single_stage_service = new Free_Library_MCP_Private_PDF_Import_Service( $single_stage_uploads, $single_stage_writer, $single_stage_media );

	$single_stage_preflight = $single_stage_service->execute( mcp_private_args( 'preflight' ) );

	$single_stage_args                      = mcp_private_args( 'stage' );
	$single_stage_args['preflight_receipt'] = $single_stage_preflight['collision_receipt'];

	$GLOBALS['wpdb']->single_row_fault_enabled    = true;
	$GLOBALS['wpdb']->single_row_fault_pattern    = 'item_versions WHERE id =';
	$GLOBALS['wpdb']->single_row_fault_mode       = $single_stage_fault['mode'];
	$GLOBALS['wpdb']->single_row_fault_result     = $single_stage_fault['result'];
	$GLOBALS['wpdb']->single_row_fault_diagnostic = $single_stage_fault['diagnostic'];
	$GLOBALS['wpdb']->single_row_fault_hits       = 0;

	$single_stage_result      = $single_stage_service->execute( $single_stage_args );
	$single_stage_reported_id = is_array( $single_stage_result ) ? (string) ( $single_stage_result['staged_version_id'] ?? 'missing' ) : 'not-returned';
	mcp_private_assert( is_wp_error( $single_stage_result ) && 'mcp_private_import_stage_row_invalid' === $single_stage_result->get_error_code() && array( 'status' => 409 ) === $single_stage_result->get_error_data(), sprintf( 'A %s version-row identity must retain the stage row-invalid 409 (reported staged ID: %s).', $single_stage_fault_label, $single_stage_reported_id ) );
	mcp_private_assert(
		1 === $GLOBALS['wpdb']->single_row_fault_hits &&
		1 === $single_stage_uploads->stage_calls &&
		1 === $single_stage_media->cancel_calls &&
		0 === $single_stage_uploads->process_calls &&
		0 === $single_stage_writer->create_calls &&
		0 === $single_stage_writer->update_calls &&
		$GLOBALS['wpdb']->observed_update_calls === $GLOBALS['wpdb']->update_calls &&
		$GLOBALS['wpdb']->observed_items === $GLOBALS['wpdb']->items &&
		$GLOBALS['wpdb']->observed_versions === $GLOBALS['wpdb']->versions,
		sprintf( 'The %s stage refusal attempts compensation once without writer work or mutation after the provider postimage.', $single_stage_fault_label )
	);
}

mcp_private_reset();
$canonical_stage_uploads = new MCP_Private_PDF_Fake_Uploads();
$canonical_stage_writer  = new MCP_Private_PDF_Fake_Writer();
$canonical_stage_media   = new MCP_Private_PDF_Fake_Media();
$canonical_stage_service = new Free_Library_MCP_Private_PDF_Import_Service( $canonical_stage_uploads, $canonical_stage_writer, $canonical_stage_media );

$canonical_stage_preflight = $canonical_stage_service->execute( mcp_private_args( 'preflight' ) );
mcp_private_assert( ! is_wp_error( $canonical_stage_preflight ), 'The canonical-ID stage control should begin with a healthy preflight.' );
$canonical_stage_args = mcp_private_args( 'stage' );

$canonical_stage_args['preflight_receipt'] = $canonical_stage_preflight['collision_receipt'];

$GLOBALS['wpdb']->single_row_fault_enabled = true;
$GLOBALS['wpdb']->single_row_fault_pattern = 'item_versions WHERE id =';
$GLOBALS['wpdb']->single_row_fault_mode    = 'canonical_id';
$GLOBALS['wpdb']->single_row_fault_hits    = 0;

$canonical_stage_result = $canonical_stage_service->execute( $canonical_stage_args );
$canonical_stored_id    = (int) $GLOBALS['wpdb']->insert_id;
mcp_private_assert(
	! is_wp_error( $canonical_stage_result ) &&
		'staged' === $canonical_stage_result['operation_state'] &&
		$canonical_stored_id === (int) $canonical_stage_result['staged_version_id'] &&
		$canonical_stored_id === (int) $GLOBALS['wpdb']->versions[ $canonical_stored_id ]['id'],
	'A canonical decimal-string single-row ID should stage the exact persisted version.'
);
mcp_private_assert( 2 === $GLOBALS['wpdb']->single_row_fault_hits && 1 === $canonical_stage_uploads->stage_calls && 0 === $canonical_stage_media->cancel_calls, 'A healthy canonical-ID stage should validate both observed rows without compensation.' );

mcp_private_reset();
$process_read_uploads = new MCP_Private_PDF_Fake_Uploads();
$process_read_writer  = new MCP_Private_PDF_Fake_Writer();
$process_read_media   = new MCP_Private_PDF_Fake_Media();
$process_read_service = new Free_Library_MCP_Private_PDF_Import_Service( $process_read_uploads, $process_read_writer, $process_read_media );

$process_read_preflight = $process_read_service->execute( mcp_private_args( 'preflight' ) );
mcp_private_assert( ! is_wp_error( $process_read_preflight ), 'The process readback witness should begin with healthy preflight.' );
$process_read_stage_args = mcp_private_args( 'stage' );

$process_read_stage_args['preflight_receipt'] = $process_read_preflight['collision_receipt'];

$process_read_stage = $process_read_service->execute( $process_read_stage_args );
mcp_private_assert( ! is_wp_error( $process_read_stage ), 'The process readback witness should persist a healthy staged row.' );
$GLOBALS['wpdb']->single_row_fault_enabled = true;
$GLOBALS['wpdb']->single_row_fault_pattern = 'item_versions WHERE id =';
$GLOBALS['wpdb']->single_row_fault_mode    = 'wrong_id';
$GLOBALS['wpdb']->single_row_fault_hits    = 0;

$process_read_result = $process_read_service->execute( mcp_private_args( 'process' ) );
mcp_private_assert(
	is_wp_error( $process_read_result ) &&
		'mcp_private_import_database_unavailable' === $process_read_result->get_error_code() &&
		array( 'status' => 503 ) === $process_read_result->get_error_data() &&
		'The private PDF import could not be completed. Please retry.' === $process_read_result->get_error_message(),
	'A mismatched version row after provider processing should return the exact redacted database-unavailable result.'
);
mcp_private_assert(
	1 === $GLOBALS['wpdb']->single_row_fault_hits &&
	1 === $process_read_uploads->process_calls &&
	0 === $process_read_media->cancel_calls &&
	0 === $process_read_writer->create_calls &&
	0 === $process_read_writer->update_calls &&
	$GLOBALS['wpdb']->observed_update_calls === $GLOBALS['wpdb']->update_calls &&
	$GLOBALS['wpdb']->observed_items === $GLOBALS['wpdb']->items &&
	$GLOBALS['wpdb']->observed_versions === $GLOBALS['wpdb']->versions,
	'A process readback refusal should preserve the post-provider database state and stop before metadata or item-writer work.'
);
$GLOBALS['wpdb']->single_row_fault_enabled = false;
$GLOBALS['wpdb']->last_error               = '';

$process_read_retry = $process_read_service->execute( mcp_private_args( 'process' ) );
mcp_private_assert(
	! is_wp_error( $process_read_retry ) &&
		'processed' === $process_read_retry['operation_state'] &&
		1 === $process_read_uploads->process_calls &&
		0 === $process_read_writer->create_calls &&
		0 === $process_read_writer->update_calls,
	'A healthy retry should reconcile the processed provider row without repeating provider or item-writer work.'
);

mcp_private_reset();
$finalize_read_uploads = new MCP_Private_PDF_Fake_Uploads();
$finalize_read_writer  = new MCP_Private_PDF_Fake_Writer();
$finalize_read_media   = new MCP_Private_PDF_Fake_Media();
$finalize_read_service = new Free_Library_MCP_Private_PDF_Import_Service( $finalize_read_uploads, $finalize_read_writer, $finalize_read_media );

$finalize_read_preflight = $finalize_read_service->execute( mcp_private_args( 'preflight' ) );
mcp_private_assert( ! is_wp_error( $finalize_read_preflight ), 'The finalize readback witness should begin with healthy preflight.' );
$finalize_read_stage_args = mcp_private_args( 'stage' );

$finalize_read_stage_args['preflight_receipt'] = $finalize_read_preflight['collision_receipt'];

$finalize_read_stage = $finalize_read_service->execute( $finalize_read_stage_args );
mcp_private_assert( ! is_wp_error( $finalize_read_stage ), 'The finalize readback witness should persist a healthy staged row.' );
$finalize_read_process = $finalize_read_service->execute( mcp_private_args( 'process' ) );
mcp_private_assert( ! is_wp_error( $finalize_read_process ), 'The finalize readback witness should process the staged provider row.' );
$finalize_read_args = mcp_private_args( 'finalize' );

$finalize_read_args['preflight_receipt']   = $finalize_read_preflight['collision_receipt'];
$GLOBALS['wpdb']->single_row_fault_enabled = true;
$GLOBALS['wpdb']->single_row_fault_pattern = 'items WHERE id =';
$GLOBALS['wpdb']->single_row_fault_mode    = 'wrong_id';
$GLOBALS['wpdb']->single_row_fault_hits    = 0;

$finalize_read_result = $finalize_read_service->execute( $finalize_read_args );
mcp_private_assert(
	is_wp_error( $finalize_read_result ) &&
		'mcp_private_import_finalize_verification_failed' === $finalize_read_result->get_error_code() &&
		array( 'status' => 500 ) === $finalize_read_result->get_error_data() &&
		'The private PDF import could not be completed. Please retry.' === $finalize_read_result->get_error_message(),
	'A mismatched item row after creation should return the existing finalize verification error.'
);
mcp_private_assert(
	1 === $GLOBALS['wpdb']->single_row_fault_hits &&
	1 === $finalize_read_writer->create_calls &&
	0 === $finalize_read_writer->update_calls &&
	1 === $finalize_read_uploads->process_calls &&
	0 === $finalize_read_media->cancel_calls &&
	$GLOBALS['wpdb']->observed_update_calls === $GLOBALS['wpdb']->update_calls &&
	$GLOBALS['wpdb']->observed_items === $GLOBALS['wpdb']->items &&
	$GLOBALS['wpdb']->observed_versions === $GLOBALS['wpdb']->versions,
	'A finalize readback refusal should retain the post-writer state without cancellation, metadata writes or a second item write.'
);
$finalize_read_item_id                     = (int) $GLOBALS['wpdb']->versions[ $finalize_read_process['staged_version_id'] ]['item_id'];
$GLOBALS['wpdb']->single_row_fault_enabled = false;
$GLOBALS['wpdb']->last_error               = '';

$finalize_read_retry = $finalize_read_service->execute( $finalize_read_args );
mcp_private_assert(
	! is_wp_error( $finalize_read_retry ) &&
		'complete' === $finalize_read_retry['operation_state'] &&
		'attached' === $finalize_read_retry['cover_state'] &&
		$finalize_read_item_id === (int) $finalize_read_retry['item_id'] &&
		1 === $finalize_read_writer->create_calls &&
		0 === $finalize_read_writer->update_calls &&
		1 === $finalize_read_uploads->process_calls,
	'A retry should complete the retained cover attachment without duplicate item creation or provider processing.'
);

mcp_private_reset();
$author_read_failure_database                               = $GLOBALS['wpdb'];
$author_read_failure_database->items[19]                    = array(
	'id'           => 19,
	'author_id'    => 8,
	'title'        => 'Different title',
	'slug'         => 'different-title',
	'identifier_1' => '',
	'status'       => 'publish',
	'visibility'   => 'private',
	'item_author'  => '',
	'extra_data'   => '{}',
);
$author_read_failure_database->relationships[]              = array(
	'id'           => 1,
	'item_id'      => 19,
	'author_id'    => 1,
	'display_name' => '',
);
$author_read_failure_database->collision_rows_fault_enabled = true;
$author_read_failure_database->collision_rows_fault_pattern = 'SELECT r.author_id';
$author_read_failure_database->collision_rows_fault_result  = false;
$author_read_failure_uploads                                = new MCP_Private_PDF_Fake_Uploads();
$author_read_failure_writer                                 = new MCP_Private_PDF_Fake_Writer();
$author_read_failure_media                                  = new MCP_Private_PDF_Fake_Media();
$author_read_failure_service                                = new Free_Library_MCP_Private_PDF_Import_Service( $author_read_failure_uploads, $author_read_failure_writer, $author_read_failure_media );
$author_read_failure_items_before                           = $author_read_failure_database->items;
$author_read_failure_versions_before                        = $author_read_failure_database->versions;
$author_read_failure_result                                 = $author_read_failure_service->execute( mcp_private_args( 'preflight' ) );
mcp_private_assert( is_wp_error( $author_read_failure_result ) && 'mcp_private_import_database_unavailable' === $author_read_failure_result->get_error_code() && array( 'status' => 503 ) === $author_read_failure_result->get_error_data() && 'The private PDF import could not be completed. Please retry.' === $author_read_failure_result->get_error_message(), 'A false author-relationship read during public preflight must fail with the exact redacted database-unavailable result.' );
mcp_private_assert( 1 === $author_read_failure_database->collision_rows_fault_hits && 0 === $author_read_failure_database->version_collision_query_hits && 0 === $author_read_failure_uploads->stage_calls && 0 === $author_read_failure_uploads->process_calls && 0 === $author_read_failure_media->cancel_calls && 0 === $author_read_failure_writer->create_calls && 0 === $author_read_failure_writer->update_calls && $author_read_failure_items_before === $author_read_failure_database->items && $author_read_failure_versions_before === $author_read_failure_database->versions, 'An unavailable author relationship must stop before version reads, provider/media/writer work or changes to stored rows.' );

$collision_query_fault_families = array(
	'exact-title item lookup'      => array(
		'pattern'        => 'SELECT i.*',
		'identity_field' => 'id',
		'row_kind'       => 'item',
	),
	'author-candidate item lookup' => array(
		'pattern'        => 'SELECT DISTINCT i.*',
		'identity_field' => 'id',
		'row_kind'       => 'item',
	),
	'author relationship lookup'   => array(
		'pattern'        => 'SELECT r.author_id',
		'identity_field' => 'author_id',
		'row_kind'       => 'relationship',
	),
	'candidate-version lookup'     => array(
		'pattern'        => 'SELECT id, source_metadata, source_hash',
		'identity_field' => 'id',
		'row_kind'       => 'version',
	),
);
$collision_row_fault_cases      = array(
	'null result'           => 'null',
	'false result'          => 'false',
	'empty object result'   => 'empty_object',
	'non-list rows'         => 'non_list',
	'scalar row'            => 'scalar_row',
	'missing identity'      => 'missing_identity',
	'zero identity'         => 'zero_identity',
	'noncanonical identity' => 'noncanonical_identity',
	'overflow identity'     => 'overflow_identity',
);
foreach ( $collision_query_fault_families as $collision_family_label => $collision_family ) {
	foreach ( $collision_row_fault_cases as $collision_fault_label => $collision_fault_kind ) {
		if ( 'relationship' === $collision_family['row_kind'] ) {
			$selected_valid_row = array(
				'author_id'      => 1,
				'effective_name' => 'Author',
			);
		} elseif ( 'version' === $collision_family['row_kind'] ) {
			$selected_valid_row = array(
				'id'              => 21,
				'source_metadata' => '{}',
				'source_hash'     => '',
			);
		} else {
			$selected_valid_row = array(
				'id'           => 19,
				'author_id'    => 8,
				'title'        => 'A Private PDF',
				'slug'         => 'private-pdf-candidate',
				'identifier_1' => '',
				'status'       => 'publish',
				'visibility'   => 'private',
				'item_author'  => 'Author',
				'extra_data'   => '{}',
			);
		}
		$missing_identity_row = $selected_valid_row;
		unset( $missing_identity_row[ $collision_family['identity_field'] ] );
		$zero_identity_row                                        = $selected_valid_row;
		$zero_identity_row[ $collision_family['identity_field'] ] = 0;
		$noncanonical_identity_row                                = $selected_valid_row;
		$noncanonical_identity_row[ $collision_family['identity_field'] ] = '0' . ( 'author_id' === $collision_family['identity_field'] ? '1' : '19' );
		$overflow_identity_row                                        = $selected_valid_row;
		$overflow_identity_row[ $collision_family['identity_field'] ] = (string) PHP_INT_MAX . '0';
		$collision_fault_result                                       = null;
		switch ( $collision_fault_kind ) {
			case 'null':
				$collision_fault_result = null;
				break;
			case 'false':
				$collision_fault_result = false;
				break;
			case 'empty_object':
				$collision_fault_result = new stdClass();
				break;
			case 'non_list':
				$collision_fault_result = array( 2 => $selected_valid_row );
				break;
			case 'scalar_row':
				$collision_fault_result = array( 'private-collision-row-marker' );
				break;
			case 'missing_identity':
				$collision_fault_result = array( $missing_identity_row );
				break;
			case 'zero_identity':
				$collision_fault_result = array( $zero_identity_row );
				break;
			case 'noncanonical_identity':
				$collision_fault_result = array( $noncanonical_identity_row );
				break;
			case 'overflow_identity':
				$collision_fault_result = array( $overflow_identity_row );
				break;
		}
		mcp_private_reset();
		$collision_fault_database                               = $GLOBALS['wpdb'];
		$collision_fault_database->items[19]                    = array(
			'id'           => 19,
			'author_id'    => 8,
			'title'        => 'A Private PDF',
			'slug'         => 'private-pdf-candidate',
			'identifier_1' => '',
			'status'       => 'publish',
			'visibility'   => 'private',
			'item_author'  => 'Author',
			'extra_data'   => '{}',
		);
		$collision_fault_database->relationships[]              = array(
			'id'           => 1,
			'item_id'      => 19,
			'author_id'    => 1,
			'display_name' => '',
		);
		$collision_fault_database->collision_rows_fault_enabled = true;
		$collision_fault_database->collision_rows_fault_pattern = $collision_family['pattern'];
		$collision_fault_database->collision_rows_fault_result  = $collision_fault_result;
		$collision_fault_uploads                                = new MCP_Private_PDF_Fake_Uploads();
		$collision_fault_writer                                 = new MCP_Private_PDF_Fake_Writer();
		$collision_fault_media                                  = new MCP_Private_PDF_Fake_Media();
		$collision_fault_service                                = new Free_Library_MCP_Private_PDF_Import_Service( $collision_fault_uploads, $collision_fault_writer, $collision_fault_media );
		$collision_fault_preimage                               = wp_json_encode( array( $collision_fault_database->items, $collision_fault_database->versions ) );
		$collision_fault_response                               = $collision_fault_service->execute( mcp_private_args( 'preflight' ) );
		mcp_private_assert( is_wp_error( $collision_fault_response ) && 'mcp_private_import_database_unavailable' === $collision_fault_response->get_error_code() && array( 'status' => 503 ) === $collision_fault_response->get_error_data() && 'The private PDF import could not be completed. Please retry.' === $collision_fault_response->get_error_message(), sprintf( 'The %s must reject a %s observation with the exact redacted unavailable result.', $collision_family_label, $collision_fault_label ) );
		mcp_private_assert( 1 === $collision_fault_database->collision_rows_fault_hits && 0 === $collision_fault_uploads->stage_calls && 0 === $collision_fault_uploads->process_calls && 0 === $collision_fault_media->cancel_calls && 0 === $collision_fault_writer->create_calls && 0 === $collision_fault_writer->update_calls && wp_json_encode( array( $collision_fault_database->items, $collision_fault_database->versions ) ) === $collision_fault_preimage, sprintf( 'The %s %s fault must not reach provider/media/writer work or change stored items and versions.', $collision_family_label, $collision_fault_label ) );
	}
}

$collision_capacity_patterns = array(
	'exact-title item lookup'      => 'SELECT i.*',
	'author-candidate item lookup' => 'SELECT DISTINCT i.*',
);
foreach ( $collision_capacity_patterns as $collision_capacity_label => $collision_capacity_pattern ) {
	$five_hundred_candidates = array();
	for ( $candidate_index = 1; $candidate_index <= 500; ++$candidate_index ) {
		$five_hundred_candidates[] = array(
			'id'           => 1000 + $candidate_index,
			'author_id'    => 8,
			'title'        => 'A Private PDF',
			'slug'         => 'synthetic-collision-' . $candidate_index,
			'identifier_1' => '',
			'status'       => 'publish',
			'visibility'   => 'private',
			'item_author'  => '',
			'extra_data'   => '{}',
		);
	}
	mcp_private_reset();
	$collision_capacity_database                               = $GLOBALS['wpdb'];
	$collision_capacity_database->collision_rows_fault_enabled = true;
	$collision_capacity_database->collision_rows_fault_pattern = $collision_capacity_pattern;
	$collision_capacity_database->collision_rows_fault_result  = $five_hundred_candidates;
	$collision_capacity_uploads                                = new MCP_Private_PDF_Fake_Uploads();
	$collision_capacity_writer                                 = new MCP_Private_PDF_Fake_Writer();
	$collision_capacity_media                                  = new MCP_Private_PDF_Fake_Media();
	$collision_capacity_service                                = new Free_Library_MCP_Private_PDF_Import_Service( $collision_capacity_uploads, $collision_capacity_writer, $collision_capacity_media );
	$collision_capacity_preimage                               = wp_json_encode( array( $collision_capacity_database->items, $collision_capacity_database->versions ) );
	$collision_capacity_response                               = $collision_capacity_service->execute( mcp_private_args( 'preflight' ) );
	mcp_private_assert( ! is_wp_error( $collision_capacity_response ) && 500 === $collision_capacity_response['collision_count'] && 1 === $collision_capacity_database->collision_rows_fault_hits, sprintf( 'The %s must admit a complete 500-row candidate census.', $collision_capacity_label ) );
	mcp_private_assert( $collision_capacity_database->version_collision_query_hits <= 5, sprintf( 'The %s census must read versions in bounded batches instead of once per candidate.', $collision_capacity_label ) );
	mcp_private_assert( 0 === $collision_capacity_uploads->stage_calls && 0 === $collision_capacity_uploads->process_calls && 0 === $collision_capacity_media->cancel_calls && 0 === $collision_capacity_writer->create_calls && 0 === $collision_capacity_writer->update_calls && wp_json_encode( array( $collision_capacity_database->items, $collision_capacity_database->versions ) ) === $collision_capacity_preimage, sprintf( 'A complete 500-row %s census must not mutate state or reach provider, media or writer work.', $collision_capacity_label ) );

	$five_hundred_one_candidates   = $five_hundred_candidates;
	$five_hundred_one_candidates[] = array(
		'id'           => 1501,
		'author_id'    => 8,
		'title'        => 'A Private PDF',
		'slug'         => 'synthetic-collision-501',
		'identifier_1' => '',
		'status'       => 'publish',
		'visibility'   => 'private',
		'item_author'  => '',
		'extra_data'   => '{}',
	);
	mcp_private_reset();
	$collision_overflow_database = $GLOBALS['wpdb'];
	$collision_overflow_uploads  = new MCP_Private_PDF_Fake_Uploads();
	$collision_overflow_writer   = new MCP_Private_PDF_Fake_Writer();
	$collision_overflow_media    = new MCP_Private_PDF_Fake_Media();
	$collision_overflow_service  = new Free_Library_MCP_Private_PDF_Import_Service( $collision_overflow_uploads, $collision_overflow_writer, $collision_overflow_media );
	$empty_collision_preflight   = $collision_overflow_service->execute( mcp_private_args( 'preflight' ) );
	mcp_private_assert( ! is_wp_error( $empty_collision_preflight ) && 0 === $empty_collision_preflight['collision_count'], sprintf( 'The %s capacity case must first obtain a valid empty-catalogue receipt.', $collision_capacity_label ) );
	$collision_overflow_database->collision_rows_fault_enabled = true;
	$collision_overflow_database->collision_rows_fault_pattern = $collision_capacity_pattern;
	$collision_overflow_database->collision_rows_fault_result  = $five_hundred_one_candidates;
	$collision_overflow_preimage                               = wp_json_encode( array( $collision_overflow_database->items, $collision_overflow_database->versions ) );
	$collision_overflow_preflight                              = $collision_overflow_service->execute( mcp_private_args( 'preflight' ) );
	$collision_overflow_stage_args                             = mcp_private_args( 'stage' );
	$collision_overflow_stage_args['preflight_receipt']        = $empty_collision_preflight['collision_receipt'];
	$collision_overflow_stage                                  = $collision_overflow_service->execute( $collision_overflow_stage_args );
	$collision_overflow_preflight_failed                       = is_wp_error( $collision_overflow_preflight ) && 'mcp_private_import_database_unavailable' === $collision_overflow_preflight->get_error_code() && array( 'status' => 503 ) === $collision_overflow_preflight->get_error_data() && 'The private PDF import could not be completed. Please retry.' === $collision_overflow_preflight->get_error_message();
	$collision_overflow_stage_failed                           = is_wp_error( $collision_overflow_stage ) && 'mcp_private_import_database_unavailable' === $collision_overflow_stage->get_error_code() && array( 'status' => 503 ) === $collision_overflow_stage->get_error_data() && 'The private PDF import could not be completed. Please retry.' === $collision_overflow_stage->get_error_message();
	mcp_private_assert( $collision_overflow_preflight_failed && $collision_overflow_stage_failed, sprintf( 'The 501st row from the %s must fail both public preflight and stage from the earlier empty receipt with the existing redacted 503.', $collision_capacity_label ) );
	mcp_private_assert( 2 === $collision_overflow_database->collision_rows_fault_hits && 0 === $collision_overflow_uploads->stage_calls && 0 === $collision_overflow_uploads->process_calls && 0 === $collision_overflow_media->cancel_calls && 0 === $collision_overflow_writer->create_calls && 0 === $collision_overflow_writer->update_calls && wp_json_encode( array( $collision_overflow_database->items, $collision_overflow_database->versions ) ) === $collision_overflow_preimage, sprintf( 'The 501st %s row must preserve the full item/version preimage and stop before provider, media or writer work.', $collision_capacity_label ) );
}

mcp_private_reset();
$canonical_item_row_database                               = $GLOBALS['wpdb'];
$canonical_item_row_database->items[19]                    = array(
	'id'           => 19,
	'author_id'    => 8,
	'title'        => 'Different title',
	'slug'         => 'different-title',
	'identifier_1' => '',
	'status'       => 'publish',
	'visibility'   => 'private',
	'item_author'  => '',
	'extra_data'   => '{}',
);
$canonical_item_row_database->relationships[]              = array(
	'id'           => 1,
	'item_id'      => 19,
	'author_id'    => 1,
	'display_name' => '',
);
$canonical_item_row_database->collision_rows_fault_enabled = true;
$canonical_item_row_database->collision_rows_fault_pattern = 'SELECT DISTINCT i.*';
$canonical_item_row                                        = $canonical_item_row_database->items[19];
$canonical_item_row['id']                                  = '19';
$canonical_item_row_database->collision_rows_fault_result  = array( (object) $canonical_item_row );
$canonical_item_row_service                                = new Free_Library_MCP_Private_PDF_Import_Service( new MCP_Private_PDF_Fake_Uploads(), new MCP_Private_PDF_Fake_Writer(), new MCP_Private_PDF_Fake_Media() );
$canonical_item_row_response                               = $canonical_item_row_service->execute( mcp_private_args( 'preflight' ) );
mcp_private_assert( ! is_wp_error( $canonical_item_row_response ) && 1 === $canonical_item_row_response['collision_count'] && 1 === $canonical_item_row_database->collision_rows_fault_hits, 'A candidate item row with a canonical decimal-string ID must remain a healthy collision result.' );

mcp_private_reset();
$canonical_author_row_database                               = $GLOBALS['wpdb'];
$canonical_author_row_database->items[19]                    = array(
	'id'           => 19,
	'author_id'    => 8,
	'title'        => 'A Private PDF',
	'slug'         => 'different-title',
	'identifier_1' => '',
	'status'       => 'publish',
	'visibility'   => 'private',
	'item_author'  => '',
	'extra_data'   => '{}',
);
$canonical_author_row_database->collision_rows_fault_enabled = true;
$canonical_author_row_database->collision_rows_fault_pattern = 'SELECT r.author_id';
$canonical_author_row_database->collision_rows_fault_result  = array(
	(object) array(
		'author_id'      => '1',
		'item_id'        => 19,
		'effective_name' => 'Author',
	),
);
$canonical_author_row_service                                = new Free_Library_MCP_Private_PDF_Import_Service( new MCP_Private_PDF_Fake_Uploads(), new MCP_Private_PDF_Fake_Writer(), new MCP_Private_PDF_Fake_Media() );
$canonical_author_row_response                               = $canonical_author_row_service->execute( mcp_private_args( 'preflight' ) );
mcp_private_assert( ! is_wp_error( $canonical_author_row_response ) && 1 === $canonical_author_row_response['collision_count'] && array( 'author_set', 'title' ) === $canonical_author_row_response['candidates'][0]['reasons'], 'A relationship row with a canonical decimal-string author ID must remain a healthy author-set collision.' );

mcp_private_reset();
$canonical_version_row_database                               = $GLOBALS['wpdb'];
$canonical_version_row_database->items[19]                    = array(
	'id'           => 19,
	'author_id'    => 8,
	'title'        => 'A Private PDF',
	'slug'         => 'different-title',
	'identifier_1' => '',
	'status'       => 'publish',
	'visibility'   => 'private',
	'item_author'  => '',
	'extra_data'   => '{}',
);
$canonical_version_row_database->collision_rows_fault_enabled = true;
$canonical_version_row_database->collision_rows_fault_pattern = 'SELECT id, source_metadata, source_hash';
$canonical_version_row_database->collision_rows_fault_result  = array(
	(object) array(
		'id'              => '21',
		'item_id'         => 19,
		'source_metadata' => '{}',
		'source_hash'     => '',
	),
);
$canonical_version_row_service                                = new Free_Library_MCP_Private_PDF_Import_Service( new MCP_Private_PDF_Fake_Uploads(), new MCP_Private_PDF_Fake_Writer(), new MCP_Private_PDF_Fake_Media() );
$canonical_version_row_response                               = $canonical_version_row_service->execute( mcp_private_args( 'preflight' ) );
mcp_private_assert( ! is_wp_error( $canonical_version_row_response ) && 1 === $canonical_version_row_response['collision_count'] && 1 === $canonical_version_row_database->collision_rows_fault_hits, 'A candidate version row with a canonical decimal-string ID must remain a healthy collision result.' );

$invalid_relationship_shape_rows = array(
	'missing effective name'   => array( 'author_id' => 1, 'item_id' => 19 ),
	'nonstring effective name' => array(
		'author_id'      => 1,
		'item_id'        => 19,
		'effective_name' => 7,
	),
);
foreach ( $invalid_relationship_shape_rows as $relationship_shape_label => $relationship_shape_row ) {
	mcp_private_reset();
	$relationship_shape_database                               = $GLOBALS['wpdb'];
	$relationship_shape_database->items[19]                    = array(
		'id'           => 19,
		'author_id'    => 8,
		'title'        => 'A Private PDF',
		'slug'         => 'different-title',
		'identifier_1' => '',
		'status'       => 'publish',
		'visibility'   => 'private',
		'item_author'  => '',
		'extra_data'   => '{}',
	);
	$relationship_shape_database->collision_rows_fault_enabled = true;
	$relationship_shape_database->collision_rows_fault_pattern = 'SELECT r.author_id';
	$relationship_shape_database->collision_rows_fault_result  = array( (object) $relationship_shape_row );
	$relationship_shape_service                                = new Free_Library_MCP_Private_PDF_Import_Service( new MCP_Private_PDF_Fake_Uploads(), new MCP_Private_PDF_Fake_Writer(), new MCP_Private_PDF_Fake_Media() );
	$relationship_shape_response                               = $relationship_shape_service->execute( mcp_private_args( 'preflight' ) );
	mcp_private_assert( is_wp_error( $relationship_shape_response ) && 'mcp_private_import_database_unavailable' === $relationship_shape_response->get_error_code() && array( 'status' => 503 ) === $relationship_shape_response->get_error_data() && 'The private PDF import could not be completed. Please retry.' === $relationship_shape_response->get_error_message(), sprintf( 'A relationship row with a %s must fail as an unavailable database observation.', $relationship_shape_label ) );
}

mcp_private_reset();
$empty_relationship_name_database                               = $GLOBALS['wpdb'];
$empty_relationship_name_database->items[19]                    = array(
	'id'           => 19,
	'author_id'    => 8,
	'title'        => 'A Private PDF',
	'slug'         => 'different-title',
	'identifier_1' => '',
	'status'       => 'publish',
	'visibility'   => 'private',
	'item_author'  => '',
	'extra_data'   => '{}',
);
$empty_relationship_name_database->collision_rows_fault_enabled = true;
$empty_relationship_name_database->collision_rows_fault_pattern = 'SELECT r.author_id';
$empty_relationship_name_database->collision_rows_fault_result  = array(
	(object) array(
		'author_id'      => 1,
		'item_id'        => 19,
		'effective_name' => '',
	),
);
$empty_relationship_name_service                                = new Free_Library_MCP_Private_PDF_Import_Service( new MCP_Private_PDF_Fake_Uploads(), new MCP_Private_PDF_Fake_Writer(), new MCP_Private_PDF_Fake_Media() );
$empty_relationship_name_response                               = $empty_relationship_name_service->execute( mcp_private_args( 'preflight' ) );
mcp_private_assert( ! is_wp_error( $empty_relationship_name_response ) && 1 === $empty_relationship_name_response['collision_count'] && array( 'title' ) === $empty_relationship_name_response['candidates'][0]['reasons'], 'An empty string effective name is a valid relationship observation and does not match the requested author name.' );

mcp_private_reset();
$author_diagnostic_database                                  = $GLOBALS['wpdb'];
$author_diagnostic_database->items[19]                       = array(
	'id'           => 19,
	'author_id'    => 8,
	'title'        => 'A Private PDF',
	'slug'         => 'different-title',
	'identifier_1' => '',
	'status'       => 'publish',
	'visibility'   => 'private',
	'item_author'  => '',
	'extra_data'   => '{}',
);
$author_diagnostic_database->collision_rows_fault_enabled    = true;
$author_diagnostic_database->collision_rows_fault_pattern    = 'SELECT r.author_id';
$author_diagnostic_database->collision_rows_fault_result     = array();
$author_diagnostic_database->collision_rows_fault_diagnostic = true;
$author_diagnostic_uploads                                   = new MCP_Private_PDF_Fake_Uploads();
$author_diagnostic_writer                                    = new MCP_Private_PDF_Fake_Writer();
$author_diagnostic_media                                     = new MCP_Private_PDF_Fake_Media();
$author_diagnostic_service                                   = new Free_Library_MCP_Private_PDF_Import_Service( $author_diagnostic_uploads, $author_diagnostic_writer, $author_diagnostic_media );
$author_diagnostic_result                                    = $author_diagnostic_service->execute( mcp_private_args( 'preflight' ) );
mcp_private_assert( is_wp_error( $author_diagnostic_result ) && 'mcp_private_import_database_unavailable' === $author_diagnostic_result->get_error_code() && array( 'status' => 503 ) === $author_diagnostic_result->get_error_data() && 'The private PDF import could not be completed. Please retry.' === $author_diagnostic_result->get_error_message() && 1 === $author_diagnostic_database->collision_rows_fault_hits && 0 === $author_diagnostic_database->version_collision_query_hits, 'A diagnostic on an empty author relationship read must return 503 before a subsequent version query can clear the diagnostic.' );
mcp_private_assert( 0 === $author_diagnostic_uploads->stage_calls && 0 === $author_diagnostic_uploads->process_calls && 0 === $author_diagnostic_media->cancel_calls && 0 === $author_diagnostic_writer->create_calls && 0 === $author_diagnostic_writer->update_calls, 'An author relationship diagnostic must stop preflight before provider, media or writer work.' );

mcp_private_reset();
$late_collision_uploads   = new MCP_Private_PDF_Fake_Uploads();
$late_collision_writer    = new MCP_Private_PDF_Fake_Writer();
$late_collision_media     = new MCP_Private_PDF_Fake_Media();
$late_collision_service   = new Free_Library_MCP_Private_PDF_Import_Service( $late_collision_uploads, $late_collision_writer, $late_collision_media );
$late_collision_preflight = $late_collision_service->execute( mcp_private_args( 'preflight' ) );
mcp_private_assert( ! is_wp_error( $late_collision_preflight ) && 0 === $late_collision_preflight['collision_count'], 'The staged collision-read case starts from a healthy empty-catalogue preflight.' );
$late_collision_database                               = $GLOBALS['wpdb'];
$late_collision_database->items[19]                    = array(
	'id'           => 19,
	'author_id'    => 8,
	'title'        => 'Different title',
	'slug'         => 'different-title',
	'identifier_1' => '',
	'status'       => 'publish',
	'visibility'   => 'private',
	'item_author'  => '',
	'extra_data'   => '{}',
);
$late_collision_database->relationships[]              = array(
	'id'           => 1,
	'item_id'      => 19,
	'author_id'    => 1,
	'display_name' => '',
);
$late_collision_database->collision_rows_fault_enabled = true;
$late_collision_database->collision_rows_fault_pattern = 'SELECT r.author_id';
$late_collision_database->collision_rows_fault_result  = false;
$late_collision_items_before                           = $late_collision_database->items;
$late_collision_versions_before                        = $late_collision_database->versions;
$late_collision_stage_args                             = mcp_private_args( 'stage' );
$late_collision_stage_args['preflight_receipt']        = $late_collision_preflight['collision_receipt'];
$late_collision_stage_result                           = $late_collision_service->execute( $late_collision_stage_args );
mcp_private_assert( is_wp_error( $late_collision_stage_result ) && 'mcp_private_import_database_unavailable' === $late_collision_stage_result->get_error_code() && array( 'status' => 503 ) === $late_collision_stage_result->get_error_data() && 'The private PDF import could not be completed. Please retry.' === $late_collision_stage_result->get_error_message(), 'A failed author read after a clean preflight must stop the later stage with the existing redacted unavailable result.' );
mcp_private_assert( 1 === $late_collision_database->collision_rows_fault_hits && 0 === $late_collision_uploads->stage_calls && 0 === $late_collision_uploads->process_calls && 0 === $late_collision_media->cancel_calls && 0 === $late_collision_writer->create_calls && 0 === $late_collision_writer->update_calls && $late_collision_items_before === $late_collision_database->items && $late_collision_versions_before === $late_collision_database->versions, 'A late author-read failure preserves the newly observed candidate and performs no provider, media, writer or database mutation.' );

mcp_private_reset();
$type_admission_uploads   = new MCP_Private_PDF_Fake_Uploads();
$type_admission_writer    = new MCP_Private_PDF_Fake_Writer();
$type_admission_service   = new Free_Library_MCP_Private_PDF_Import_Service( $type_admission_uploads, $type_admission_writer, new MCP_Private_PDF_Fake_Media() );
$type_admission_preflight = $type_admission_service->execute( mcp_private_args( 'preflight' ) );
mcp_private_assert( ! is_wp_error( $type_admission_preflight ), 'A healthy preflight should prime private helper table names.' );
$type_admission_versions_table      = Free_Library_Database::instance()->get_table_name( 'item_versions' );
$type_admission_relationships_table = Free_Library_Database::instance()->get_table_name( 'item_author_relationships' );
$type_admission_authors_table       = Free_Library_Database::instance()->get_table_name( 'authors' );
mcp_private_assert( 'wp_free_library_item_versions' === $type_admission_versions_table, 'Healthy table lookup should use the fake WordPress prefix.' );

$candidate_versions_method        = new ReflectionMethod( $type_admission_service, 'candidate_version_map' );
$candidate_author_method          = new ReflectionMethod( $type_admission_service, 'candidate_author_map' );
$type_admission_healthy_wpdb      = $GLOBALS['wpdb'];
$type_admission_malformed_handles = array( MCP_Private_PDF_Fake_WPDB::class, null, false, array() );
$type_admission_versions_failed   = false;
$type_admission_author_failed     = false;
try {
	foreach ( $type_admission_malformed_handles as $malformed_handle ) {
		mcp_private_reset( $malformed_handle );
		try {
			$version_result = $candidate_versions_method->invoke( $type_admission_service, array( 20 ), array( 'content_sha256' => str_repeat( 'a', 64 ) ) );
		} catch ( Throwable $error ) {
			unset( $error );
			$type_admission_versions_failed = true;
			$version_result                 = null;
		}
		if ( ! ( $version_result instanceof WP_Error ) || 'mcp_private_import_database_unavailable' !== $version_result->get_error_code() || array( 'status' => 503 ) !== $version_result->get_error_data() || 'The private PDF import could not be completed. Please retry.' !== $version_result->get_error_message() ) {
			$type_admission_versions_failed = true;
		}
		try {
			$author_result = $candidate_author_method->invoke( $type_admission_service, array( 20 ), $type_admission_relationships_table, $type_admission_authors_table );
		} catch ( Throwable $error ) {
			unset( $error );
			$type_admission_author_failed = true;
			$author_result                = null;
		}
		if ( ! ( $author_result instanceof WP_Error ) || 'mcp_private_import_database_unavailable' !== $author_result->get_error_code() ) {
			$type_admission_author_failed = true;
		}
	}
} finally {
	mcp_private_reset( $type_admission_healthy_wpdb );
}
mcp_private_assert( ! $type_admission_versions_failed, 'Private candidate version reads must return the exact database-unavailable error for malformed database handles.' );
mcp_private_assert( ! $type_admission_author_failed, 'Private candidate author reads must return the exact database-unavailable error for malformed database handles.' );

mcp_private_reset();
$diagnostic_uploads                      = new MCP_Private_PDF_Fake_Uploads();
$diagnostic_writer                       = new MCP_Private_PDF_Fake_Writer();
$diagnostic_service                      = new Free_Library_MCP_Private_PDF_Import_Service( $diagnostic_uploads, $diagnostic_writer, new MCP_Private_PDF_Fake_Media() );
$diagnostic_db                           = $GLOBALS['wpdb'];
$diagnostic_db->diagnostic_query_pattern = 'SELECT DISTINCT i.*';
$diagnostic_items_before                 = $diagnostic_db->items;
$diagnostic_versions_before              = $diagnostic_db->versions;
$diagnostic_preflight                    = $diagnostic_service->execute( mcp_private_args( 'preflight' ) );
mcp_private_assert( is_wp_error( $diagnostic_preflight ) && 'mcp_private_import_database_unavailable' === $diagnostic_preflight->get_error_code() && array( 'status' => 503 ) === $diagnostic_preflight->get_error_data() && 'The private PDF import could not be completed. Please retry.' === $diagnostic_preflight->get_error_message(), 'A selected author-collision query diagnostic must fail preflight with the existing redacted unavailable result.' );
mcp_private_assert( 1 === $diagnostic_db->diagnostic_query_hits && 0 === $diagnostic_uploads->stage_calls && 0 === $diagnostic_uploads->process_calls && 0 === $diagnostic_writer->create_calls && 0 === $diagnostic_writer->update_calls && $diagnostic_items_before === $diagnostic_db->items && $diagnostic_versions_before === $diagnostic_db->versions, 'The collision query fault must not reach upload or writer work or alter the empty catalogue.' );

mcp_private_reset();
$unready_uploads = new MCP_Private_PDF_Fake_Uploads();
$unready_service = new Free_Library_MCP_Private_PDF_Import_Service( $unready_uploads, new MCP_Private_PDF_Fake_Writer(), new MCP_Private_PDF_Fake_Media() );
$ready_preflight = $unready_service->execute( mcp_private_args( 'preflight' ) );
$GLOBALS['mcp_private_encryption_ready'] = false;
$unready_stage_args = mcp_private_args( 'stage' );
$unready_stage_args['preflight_receipt'] = $ready_preflight['collision_receipt'];
$unready_stage = $unready_service->execute( $unready_stage_args );
mcp_private_assert( is_wp_error( $unready_stage ) && 503 === $unready_stage->get_error_data()['status'] && 0 === $unready_uploads->stage_calls && empty( $GLOBALS['wpdb']->versions ), 'Unavailable private encryption must stop stage before provider or database writes.' );

mcp_private_reset();
$unavailable_uploads = new MCP_Private_PDF_Fake_Uploads();
$unavailable_service = new Free_Library_MCP_Private_PDF_Import_Service( $unavailable_uploads, new MCP_Private_PDF_Fake_Writer(), new MCP_Private_PDF_Fake_Media() );
$GLOBALS['mcp_private_drive_authorized'] = false;
$provider_unavailable_preflight          = $unavailable_service->execute( mcp_private_args( 'preflight' ) );
mcp_private_assert( false === $unavailable_service->is_available(), 'An unauthorised Drive provider must report the private import unavailable.' );
mcp_private_assert( is_wp_error( $provider_unavailable_preflight ) && 'mcp_private_import_provider_unavailable' === $provider_unavailable_preflight->get_error_code() && 503 === $provider_unavailable_preflight->get_error_data()['status'] && 0 === $unavailable_uploads->stage_calls, 'Unauthorised Drive must fail preflight with a finite unavailable error before provider work.' );
$GLOBALS['mcp_private_drive_authorized'] = true;

mcp_private_reset();
$uploads = new MCP_Private_PDF_Fake_Uploads();
$media = new MCP_Private_PDF_Fake_Media();
$writer = new MCP_Private_PDF_Fake_Writer();
$service = new Free_Library_MCP_Private_PDF_Import_Service( $uploads, $writer, $media );
$preflight = $service->execute( mcp_private_args( 'preflight' ) );
mcp_private_assert( ! is_wp_error( $preflight ) && 0 === $preflight['collision_count'], 'An empty catalogue should preflight without collisions.' );
$raw_key = 'private-pdf-import-0001';
mcp_private_assert( false === strpos( json_encode( $preflight ), $raw_key ), 'The raw idempotency key must not be returned.' );

$stage_args = mcp_private_args( 'stage' );
$stage_args['preflight_receipt'] = $preflight['collision_receipt'];
$staged = $service->execute( $stage_args );
mcp_private_assert( ! is_wp_error( $staged ) && 'staged' === $staged['operation_state'] && 'https://upload.invalid/private-token' === $staged['upload_url'], 'Stage should return the transient resumable URL and canonical staged ID.' );
mcp_private_assert( false === strpos( json_encode( $GLOBALS['wpdb']->versions ), $raw_key ), 'The raw idempotency key must not be stored in source metadata.' );
$stage_replay = $service->execute( $stage_args );
mcp_private_assert( ! is_wp_error( $stage_replay ) && 1 === $uploads->stage_calls && 1 === $uploads->privacy_checks && array( 'drive-1' ) === $uploads->privacy_provider_ids && 'https://upload.invalid/private-token' === $stage_replay['upload_url'], 'An exact pending stage replay must reprove current provider privacy without allocating another upload.' );
$privacy_replay_preimage = wp_json_encode( array( $GLOBALS['wpdb']->versions, $GLOBALS['wpdb']->items ) );
foreach ( array( false, null, 1, new WP_Error( 'provider_failure', 'Untrusted provider detail.', array( 'status' => 503 ) ) ) as $privacy_result ) {
    $uploads->privacy_result = $privacy_result;
    $privacy_denied_replay = $service->execute( $stage_args );
    mcp_private_assert( is_wp_error( $privacy_denied_replay ) && 'mcp_private_import_staging_privacy_unavailable' === $privacy_denied_replay->get_error_code() && 503 === $privacy_denied_replay->get_error_data()['status'], 'An unproved replay must not return the retained raw provider upload credential.' );
    mcp_private_assert( $privacy_replay_preimage === wp_json_encode( array( $GLOBALS['wpdb']->versions, $GLOBALS['wpdb']->items ) ) && 1 === $uploads->stage_calls && 0 === $uploads->process_calls, 'A refused privacy replay must retain its exact native state without another allocation.' );
}
$uploads->privacy_result = true;

$valid_staged_metadata = $GLOBALS['wpdb']->versions[ $staged['staged_version_id'] ]['source_metadata'];
$valid_staged_document = json_decode( $valid_staged_metadata, true );
mcp_private_assert( 'private.pdf' === ( $valid_staged_document['arrival_name'] ?? null ), 'The name as it was given is kept for the file record.' );
$encoded_upload_tag    = $valid_staged_document['mcp_private_import']['encrypted_upload_url']['tag'] ?? '';
$decoded_upload_tag    = is_string( $encoded_upload_tag ) ? base64_decode( $encoded_upload_tag, true ) : false;
mcp_private_assert( is_string( $decoded_upload_tag ) && 16 === strlen( $decoded_upload_tag ), 'A staged AES-GCM upload URL must persist a decodable 16-byte authentication tag.' );
$permission_versions_before = $GLOBALS['wpdb']->versions;
$permission_items_before = $GLOBALS['wpdb']->items;
$permission_lock_calls_before = $GLOBALS['wpdb']->lock_calls;
$permission_effects_before = array( $uploads->stage_calls, $uploads->process_calls, $writer->create_calls, $writer->update_calls, $media->cancel_calls );
$GLOBALS['mcp_private_admin'] = false;
foreach ( array( 'preflight', 'stage', 'process', 'finalize', 'status' ) as $denied_action ) {
    $denied_arguments = mcp_private_args( $denied_action );
    if ( in_array( $denied_action, array( 'stage', 'finalize' ), true ) ) {
        $denied_arguments['preflight_receipt'] = $preflight['collision_receipt'];
    }
    foreach ( array( 'preview', 'execute' ) as $denied_method ) {
        $denied_import = $service->$denied_method( $denied_arguments );
        mcp_private_assert( is_wp_error( $denied_import ) && 'mcp_private_import_forbidden' === $denied_import->get_error_code() && 403 === $denied_import->get_error_data()['status'], 'Lost editorial authority must deny every direct import preview/action, including an already staged operation.' );
    }
}
mcp_private_assert( $permission_versions_before === $GLOBALS['wpdb']->versions && $permission_items_before === $GLOBALS['wpdb']->items && $permission_lock_calls_before === $GLOBALS['wpdb']->lock_calls && $permission_effects_before === array( $uploads->stage_calls, $uploads->process_calls, $writer->create_calls, $writer->update_calls, $media->cancel_calls ), 'Permission loss must preserve staged recovery data without locks, provider or writer effects.' );
$GLOBALS['mcp_private_admin'] = true;
$operation_lookup_row     = $GLOBALS['wpdb']->versions[ $staged['staged_version_id'] ];
$operation_missing_id_row = $operation_lookup_row;
unset( $operation_missing_id_row['id'] );
$operation_zero_id_row               = $operation_lookup_row;
$operation_zero_id_row['id']         = 0;
$operation_noncanonical_id_row       = $operation_lookup_row;
$operation_noncanonical_id_row['id'] = '0' . (string) $staged['staged_version_id'];
$operation_boolean_id_row            = $operation_lookup_row;
$operation_boolean_id_row['id']      = true;
$operation_float_id_row              = $operation_lookup_row;
$operation_float_id_row['id']        = 1.5;
$operation_overflow_id_row           = $operation_lookup_row;
$operation_overflow_id_row['id']     = (string) PHP_INT_MAX . '0';
$operation_second_row                = $operation_lookup_row;
$operation_second_row['id']          = (int) $staged['staged_version_id'] + 1;
$operation_third_row                 = $operation_lookup_row;
$operation_third_row['id']           = (int) $staged['staged_version_id'] + 2;
$operation_lookup_fault_cases        = array(
	'null result'              => null,
	'false result'             => false,
	'empty object result'      => new stdClass(),
	'string result'            => 'private-operation-read-marker',
	'non-list keyed rows'      => array( 'operation' => (object) $operation_lookup_row ),
	'scalar list row'          => array( 'malformed-row-marker' ),
	'missing ID'               => array( (object) $operation_missing_id_row ),
	'zero ID'                  => array( (object) $operation_zero_id_row ),
	'noncanonical decimal ID'  => array( (object) $operation_noncanonical_id_row ),
	'boolean ID'               => array( (object) $operation_boolean_id_row ),
	'float ID'                 => array( (object) $operation_float_id_row ),
	'overflow decimal ID'      => array( (object) $operation_overflow_id_row ),
	'more than two valid rows' => array( (object) $operation_lookup_row, (object) $operation_second_row, (object) $operation_third_row ),
);
$operation_lookup_items_before       = $GLOBALS['wpdb']->items;
$operation_lookup_versions_before    = $GLOBALS['wpdb']->versions;
$operation_lookup_effects_before     = array(
	$uploads->stage_calls,
	$uploads->process_calls,
	$media->cancel_calls,
	$writer->create_calls,
	$writer->update_calls,
);
foreach ( $operation_lookup_fault_cases as $operation_fault_label => $operation_fault_result ) {
	$GLOBALS['wpdb']->last_error                      = '';
	$GLOBALS['wpdb']->operation_rows_fault_enabled    = true;
	$GLOBALS['wpdb']->operation_rows_fault_result     = $operation_fault_result;
	$GLOBALS['wpdb']->operation_rows_fault_diagnostic = false;
	$GLOBALS['wpdb']->operation_rows_fault_hits       = 0;
	$operation_fault_response                         = $service->execute( $stage_args );
	mcp_private_assert( is_wp_error( $operation_fault_response ) && 'mcp_private_import_database_unavailable' === $operation_fault_response->get_error_code() && array( 'status' => 503 ) === $operation_fault_response->get_error_data() && 'The private PDF import could not be completed. Please retry.' === $operation_fault_response->get_error_message(), sprintf( 'The %s operation lookup must fail with the existing redacted database-unavailable result.', $operation_fault_label ) );
	mcp_private_assert( 1 === $GLOBALS['wpdb']->operation_rows_fault_hits && $operation_lookup_items_before === $GLOBALS['wpdb']->items && $operation_lookup_versions_before === $GLOBALS['wpdb']->versions && array( $uploads->stage_calls, $uploads->process_calls, $media->cancel_calls, $writer->create_calls, $writer->update_calls ) === $operation_lookup_effects_before, sprintf( 'The %s operation lookup must not alter state or reach provider, media, or writer calls.', $operation_fault_label ) );
	$GLOBALS['wpdb']->operation_rows_fault_enabled = false;
}
$operation_canonical_id_row                       = $operation_lookup_row;
$operation_canonical_id_row['id']                 = (string) $staged['staged_version_id'];
$GLOBALS['wpdb']->last_error                      = '';
$GLOBALS['wpdb']->operation_rows_fault_enabled    = true;
$GLOBALS['wpdb']->operation_rows_fault_result     = array( (object) $operation_canonical_id_row );
$GLOBALS['wpdb']->operation_rows_fault_diagnostic = false;
$GLOBALS['wpdb']->operation_rows_fault_hits       = 0;
$operation_canonical_replay                       = $service->execute( $stage_args );
mcp_private_assert( ! is_wp_error( $operation_canonical_replay ) && 'staged' === $operation_canonical_replay['operation_state'] && 'https://upload.invalid/private-token' === $operation_canonical_replay['upload_url'], 'A canonical decimal-string operation-row ID must replay the existing staged session.' );
mcp_private_assert( 1 === $GLOBALS['wpdb']->operation_rows_fault_hits && $operation_lookup_items_before === $GLOBALS['wpdb']->items && $operation_lookup_versions_before === $GLOBALS['wpdb']->versions && array( $uploads->stage_calls, $uploads->process_calls, $media->cancel_calls, $writer->create_calls, $writer->update_calls ) === $operation_lookup_effects_before, 'A canonical string-ID replay must not write state or repeat provider, media, or writer work.' );
$GLOBALS['wpdb']->operation_rows_fault_enabled    = false;
$GLOBALS['wpdb']->last_error                      = '';
$GLOBALS['wpdb']->operation_rows_fault_enabled    = true;
$GLOBALS['wpdb']->operation_rows_fault_result     = array( (object) $operation_lookup_row, (object) $operation_second_row );
$GLOBALS['wpdb']->operation_rows_fault_diagnostic = false;
$GLOBALS['wpdb']->operation_rows_fault_hits       = 0;
$operation_ambiguous_replay                       = $service->execute( $stage_args );
mcp_private_assert( is_wp_error( $operation_ambiguous_replay ) && 'mcp_private_import_operation_ambiguous' === $operation_ambiguous_replay->get_error_code() && array( 'status' => 409 ) === $operation_ambiguous_replay->get_error_data() && 'The private PDF import could not be completed. Please retry.' === $operation_ambiguous_replay->get_error_message(), 'Two valid operation rows must retain the existing redacted ambiguous-session conflict.' );
mcp_private_assert( 1 === $GLOBALS['wpdb']->operation_rows_fault_hits && $operation_lookup_items_before === $GLOBALS['wpdb']->items && $operation_lookup_versions_before === $GLOBALS['wpdb']->versions && array( $uploads->stage_calls, $uploads->process_calls, $media->cancel_calls, $writer->create_calls, $writer->update_calls ) === $operation_lookup_effects_before, 'An ambiguous operation lookup must not alter state or reach provider, media, or writer calls.' );
$GLOBALS['wpdb']->operation_rows_fault_enabled    = false;
$GLOBALS['wpdb']->last_error                      = '';
$GLOBALS['wpdb']->operation_rows_fault_enabled    = true;
$GLOBALS['wpdb']->operation_rows_fault_result     = array();
$GLOBALS['wpdb']->operation_rows_fault_diagnostic = true;
$GLOBALS['wpdb']->operation_rows_fault_hits       = 0;
$operation_diagnostic_replay                      = $service->execute( $stage_args );
mcp_private_assert( is_wp_error( $operation_diagnostic_replay ) && 'mcp_private_import_database_unavailable' === $operation_diagnostic_replay->get_error_code() && array( 'status' => 503 ) === $operation_diagnostic_replay->get_error_data() && 'The private PDF import could not be completed. Please retry.' === $operation_diagnostic_replay->get_error_message(), 'An empty operation-row result with a database diagnostic must fail with the existing redacted unavailable result.' );
mcp_private_assert( 1 === $GLOBALS['wpdb']->operation_rows_fault_hits && $operation_lookup_items_before === $GLOBALS['wpdb']->items && $operation_lookup_versions_before === $GLOBALS['wpdb']->versions && array( $uploads->stage_calls, $uploads->process_calls, $media->cancel_calls, $writer->create_calls, $writer->update_calls ) === $operation_lookup_effects_before, 'A diagnosed operation lookup must not alter state or reach provider, media, or writer calls.' );
$GLOBALS['wpdb']->operation_rows_fault_enabled    = false;
$GLOBALS['wpdb']->last_error                      = '';
$GLOBALS['wpdb']->operation_rows_fault_enabled    = true;
$GLOBALS['wpdb']->operation_rows_fault_result     = null;
$GLOBALS['wpdb']->operation_rows_fault_diagnostic = false;
$GLOBALS['wpdb']->operation_rows_fault_hits       = 0;
$operation_preflight_null                         = $service->execute( mcp_private_args( 'preflight' ) );
mcp_private_assert( is_wp_error( $operation_preflight_null ) && 'mcp_private_import_database_unavailable' === $operation_preflight_null->get_error_code() && array( 'status' => 503 ) === $operation_preflight_null->get_error_data() && 'The private PDF import could not be completed. Please retry.' === $operation_preflight_null->get_error_message(), 'A null operation lookup during public preflight must fail with the existing redacted unavailable result.' );
mcp_private_assert( 1 === $GLOBALS['wpdb']->operation_rows_fault_hits && $operation_lookup_items_before === $GLOBALS['wpdb']->items && $operation_lookup_versions_before === $GLOBALS['wpdb']->versions && array( $uploads->stage_calls, $uploads->process_calls, $media->cancel_calls, $writer->create_calls, $writer->update_calls ) === $operation_lookup_effects_before, 'A null preflight lookup must not alter state or reach provider, media, or writer calls.' );
$GLOBALS['wpdb']->last_error                = '';
$GLOBALS['wpdb']->operation_rows_fault_hits = 0;
$operation_status_null                      = $service->execute( mcp_private_args( 'status' ) );
mcp_private_assert( is_wp_error( $operation_status_null ) && 'mcp_private_import_database_unavailable' === $operation_status_null->get_error_code() && array( 'status' => 503 ) === $operation_status_null->get_error_data() && 'The private PDF import could not be completed. Please retry.' === $operation_status_null->get_error_message(), 'A null operation lookup during public status must fail with the existing redacted unavailable result.' );
mcp_private_assert( 1 === $GLOBALS['wpdb']->operation_rows_fault_hits && $operation_lookup_items_before === $GLOBALS['wpdb']->items && $operation_lookup_versions_before === $GLOBALS['wpdb']->versions && array( $uploads->stage_calls, $uploads->process_calls, $media->cancel_calls, $writer->create_calls, $writer->update_calls ) === $operation_lookup_effects_before, 'A null status lookup must not alter state or reach provider, media, or writer calls.' );
$GLOBALS['wpdb']->operation_rows_fault_enabled    = false;
$GLOBALS['wpdb']->operation_rows_fault_diagnostic = false;

$tampered_staged_metadata = json_decode( $valid_staged_metadata, true );
$tampered_staged_metadata['mcp_private_import']['trace_id'] = 'flimp_000000000000000000000000';
$GLOBALS['wpdb']->versions[ $staged['staged_version_id'] ]['source_metadata'] = json_encode( $tampered_staged_metadata );
$tampered_process = $service->execute( array( 'action' => 'process', 'idempotency_key' => $raw_key ) );
mcp_private_assert( is_wp_error( $tampered_process ) && 409 === $tampered_process->get_error_data()['status'] && 0 === $uploads->process_calls, 'A valid-looking trace edit without a server authority receipt must fail before provider I/O.' );
$tampered_staged_metadata = json_decode( $valid_staged_metadata, true );
$tampered_staged_metadata['mcp_private_import']['intent_fingerprint'] = str_repeat( '0', 64 );
$GLOBALS['wpdb']->versions[ $staged['staged_version_id'] ]['source_metadata'] = json_encode( $tampered_staged_metadata );
$tampered_status = $service->execute( array( 'action' => 'status', 'idempotency_key' => $raw_key ) );
mcp_private_assert( is_wp_error( $tampered_status ) && 409 === $tampered_status->get_error_data()['status'], 'A valid-looking intent edit without a server authority receipt must fail status closed.' );
$tampered_staged_metadata = json_decode( $valid_staged_metadata, true );
$tampered_staged_metadata['mcp_private_import']['cover_state'] = 'invalid';
$GLOBALS['wpdb']->versions[ $staged['staged_version_id'] ]['source_metadata'] = json_encode( $tampered_staged_metadata );
$tampered_cover_state = $service->execute( array( 'action' => 'status', 'idempotency_key' => $raw_key ) );
mcp_private_assert( is_wp_error( $tampered_cover_state ) && 409 === $tampered_cover_state->get_error_data()['status'], 'An invalid durable cover state must fail closed.' );
$GLOBALS['wpdb']->versions[ $staged['staged_version_id'] ]['source_metadata'] = $valid_staged_metadata;

$processed = $service->execute( array( 'action' => 'process', 'idempotency_key' => $raw_key ) );
mcp_private_assert( ! is_wp_error( $processed ) && 'processed' === $processed['operation_state'] && 1 === $uploads->process_calls && array( true ) === $uploads->process_auto_select_cover, 'Process should require and process the exact staged row with cover generation enabled.' );
mcp_private_assert( 'staged' === $processed['cover_state'] && 'drive-processed' === $GLOBALS['wpdb']->versions[ $processed['staged_version_id'] ]['source_value'], 'The first process call must reconcile the promoted provider ID and persist the staged cover state.' );
mcp_private_assert( false === strpos( json_encode( $GLOBALS['wpdb']->versions ), 'encrypted_upload_url' ), 'Successful process must remove the encrypted upload URL.' );
$processed_metadata = json_decode( $GLOBALS['wpdb']->versions[ $processed['staged_version_id'] ]['source_metadata'], true );
mcp_private_assert( array( 'jbig2', 'jpeg2000_jpx' ) === $processed_metadata['mcp_private_import']['reader_compatibility']['detected_pdf_features'] && 'not_probed' === $processed_metadata['mcp_private_import']['reader_compatibility']['state'], 'Processing should retain static PDF features while keeping renderer compatibility explicitly unprobed.' );
$process_replay = $service->execute( array( 'action' => 'process', 'idempotency_key' => $raw_key ) );
mcp_private_assert( ! is_wp_error( $process_replay ) && 1 === $uploads->process_calls, 'Processed replay must avoid provider I/O.' );

$final_args = mcp_private_args( 'finalize' );
$final_args['preflight_receipt'] = $preflight['collision_receipt'];
$GLOBALS['wpdb']->items[20] = array( 'id' => 20, 'author_id' => 8, 'title' => 'A Private PDF', 'slug' => 'a-private-pdf', 'identifier_1' => '', 'status' => 'publish', 'visibility' => 'private', 'item_author' => 'Different Author', 'extra_data' => '{}' );
$stale_finalize_args = $final_args;
$stale_finalize_args['accept_collisions'] = true;
$stale_finalize = $service->execute( $stale_finalize_args );
mcp_private_assert( ! is_wp_error( $stale_finalize ) && true === $stale_finalize['collision_warning'] && 0 === $writer->create_calls, 'Collision acceptance must bind the current receipt and may not authorize a newly observed candidate.' );
$final_args['preflight_receipt'] = $stale_finalize['collision_receipt'];
$final_args['accept_collisions'] = true;
$complete                        = $service->execute( $final_args );
mcp_private_assert( ! is_wp_error( $complete ) && 'complete' === $complete['operation_state'] && 1 === $writer->create_calls && 'private' === $complete['privacy'] && 'attached' === $complete['cover_state'], 'Finalize should create one private item and attach the staged version cover.' );
mcp_private_assert( ! array_key_exists( 'sharing_token', $writer->create_payloads[0] ) && array( array( null, false ) ) === $writer->create_server_options && null === $GLOBALS['wpdb']->items[ $complete['item_id'] ]['sharing_token'], 'Private PDF creation omits raw sharing_token and disables default links through the trusted server argument.' );
mcp_private_assert( 'free-library/temp/u8-AbCdEf123456-pdf-cover.jpg' === ( $writer->create_payloads[0]['thumbnail_path'] ?? '' ), 'Finalize should pass the trusted staged cover to the existing item writer.' );
$complete_version_metadata = json_decode( $GLOBALS['wpdb']->versions[ $complete['version_id'] ]['source_metadata'], true );
mcp_private_assert( ! isset( $complete_version_metadata['staged_preview_path'] ) && 'attached' === $complete_version_metadata['mcp_private_import']['cover_state'], 'A verified protected cover must clear its staged path only when complete is persisted.' );
mcp_private_assert( false === strpos( json_encode( $complete ), 'drive-1' ), 'Final results must not disclose provider references.' );
// The actual finalized rows, not a handcrafted completion substitute, are admitted.
$copy_source_item = $GLOBALS['wpdb']->items[ $complete['item_id'] ];
$copy_source_version = $GLOBALS['wpdb']->versions[ $complete['version_id'] ];
$copy_predicate_database = $GLOBALS['wpdb'];
$copy_predicate_before = wp_json_encode( array( $copy_predicate_database->items, $copy_predicate_database->versions, $copy_predicate_database->update_calls, $copy_predicate_database->lock_calls, $copy_predicate_database->release_calls, $uploads->stage_calls, $uploads->process_calls, $writer->create_calls, $writer->update_calls, $media->cancel_calls ) );
$copy_predicate_trap = new class {
    public int $calls = 0;
    public function __call( $method, $arguments ) { $this->calls++; throw new RuntimeException( 'Predicate attempted collaborator/database I/O.' ); }
    public function __get( $field ) { $this->calls++; throw new RuntimeException( 'Predicate attempted database state access.' ); }
    public function __isset( $field ) { $this->calls++; throw new RuntimeException( 'Predicate attempted database state inspection.' ); }
};
$copy_predicate = new Free_Library_MCP_Private_PDF_Import_Service( $copy_predicate_trap, $copy_predicate_trap, $copy_predicate_trap );
$GLOBALS['wpdb'] = $copy_predicate_trap;
mcp_private_assert( $copy_predicate->is_completed_resource_copy_source( $copy_source_item, $copy_source_version ), 'Actual finalized owner import must be an eligible private copy source.' );
foreach ( array( 'draft' => array( 'status', 'draft' ), 'later share link' => array( 'sharing_token', 'later-owner-share' ), 'later cover change' => array( 'thumbnail_path', 'updated-owner-cover.jpg' ) ) as $case_label => list( $field, $value ) ) {
    $candidate_item = $copy_source_item; $candidate_item[ $field ] = $value;
    mcp_private_assert( $copy_predicate->is_completed_resource_copy_source( $candidate_item, $copy_source_version ), 'Completed file remains reusable after legitimate ' . $case_label . '.' );
}

$copy_predicate_faults = array(
    'unattached version' => array( 'version', 'item_id', 0 ),
    'another attachment' => array( 'version', 'item_id', $copy_source_item['id'] + 1 ),
    'missing version identity' => array( 'version', 'id', 0 ),
    'noncanonical item identity' => array( 'item', 'id', '01' ),
    'foreign item owner' => array( 'item', 'author_id', 9 ),
    'foreign version owner' => array( 'version', 'author_id', 9 ),
    'public item' => array( 'item', 'visibility', 'public' ),
    'pending file' => array( 'version', 'readiness_status', 'pending' ),
    'alternate role' => array( 'version', 'version_role', 'translated_document' ),
    'wrong provider' => array( 'version', 'source_type', 'local_file' ),
    'wrong format' => array( 'version', 'file_type', 'epub' ),
    'unencrypted bytes' => array( 'version', 'is_encrypted', 0 ),
    'empty locator' => array( 'version', 'source_value', '  ' ),
    'malformed item metadata' => array( 'item', 'extra_data', '{broken' ),
    'malformed version metadata' => array( 'version', 'source_metadata', '{broken' ),
);
foreach ( $copy_predicate_faults as $fault_label => list( $target, $field, $value ) ) {
    $candidate_item = $copy_source_item; $candidate_version = $copy_source_version;
    if ( 'item' === $target ) $candidate_item[ $field ] = $value; else $candidate_version[ $field ] = $value;
    mcp_private_assert( ! $copy_predicate->is_completed_resource_copy_source( $candidate_item, $candidate_version ), 'Completed-source predicate must deny ' . $fault_label . '.' );
}
foreach ( array( 'staged', 'processed', 'partial-complete', 'upload-url-retained', 'bad-hmac', 'bad-schema', 'bad-cover-kind' ) as $fault_label ) {
    $candidate_version = $copy_source_version;
    $metadata = json_decode( $candidate_version['source_metadata'], true );
    $envelope = $metadata['mcp_private_import'];
    if ( in_array( $fault_label, array( 'staged', 'processed' ), true ) ) $envelope['lifecycle'] = $fault_label;
    if ( 'partial-complete' === $fault_label ) unset( $envelope['completed_at_gmt'] );
    if ( 'upload-url-retained' === $fault_label ) $envelope['encrypted_upload_url'] = null;
    if ( 'bad-hmac' === $fault_label ) $envelope['authority_receipt'] = str_repeat( '0', 64 );
    if ( 'bad-schema' === $fault_label ) $envelope['schema_version'] = 2;
    if ( 'bad-cover-kind' === $fault_label ) {
        $envelope['cover_state'] = 'invalid';
        $signer = new ReflectionMethod( Free_Library_MCP_Private_PDF_Import_Service::class, 'envelope_authority_receipt' );
        $envelope['authority_receipt'] = $signer->invoke( $copy_predicate, $envelope );
    }
    $metadata['mcp_private_import'] = $envelope;
    $candidate_version['source_metadata'] = json_encode( $metadata );
    mcp_private_assert( ! $copy_predicate->is_completed_resource_copy_source( $copy_source_item, $candidate_version ), 'Completed-source predicate must deny ' . $fault_label . '.' );
}
foreach ( array( 'operation_ref', 'trace_id', 'intent_fingerprint', 'extra-key' ) as $marker_fault ) {
    $candidate_item = $copy_source_item; $extra = json_decode( $candidate_item['extra_data'], true );
    $extra['mcp_private_import'][ $marker_fault ] = 'mismatch'; $candidate_item['extra_data'] = json_encode( $extra );
    mcp_private_assert( ! $copy_predicate->is_completed_resource_copy_source( $candidate_item, $copy_source_version ), 'Completed-source predicate must require exact immutable marker ' . $marker_fault . '.' );
}
mcp_private_assert( Free_Library_MCP_Private_PDF_Import_Service::DOMAIN === Free_Library_MCP_Private_PDF_Envelope::DOMAIN && Free_Library_MCP_Private_PDF_Import_Service::ENVELOPE_VERSION === Free_Library_MCP_Private_PDF_Envelope::VERSION, 'The import service and its envelope codec must share one protocol domain and version.' );
foreach ( array( 0, 9 ) as $predicate_actor ) {
    $GLOBALS['mcp_private_actor'] = $predicate_actor; $GLOBALS['mcp_private_admin'] = true;
    mcp_private_assert( ! $copy_predicate->is_completed_resource_copy_source( $copy_source_item, $copy_source_version ), 'Anonymous/foreign admin cannot reuse an owner import.' );
}
unset( $GLOBALS['mcp_private_actor'] );
$GLOBALS['mcp_private_admin'] = true;
$GLOBALS['mcp_private_actor_throws'] = true;
mcp_private_assert( ! $copy_predicate->is_completed_resource_copy_source( $copy_source_item, $copy_source_version ), 'Principal exceptions fail the pure predicate closed.' );
unset( $GLOBALS['mcp_private_actor_throws'] );
mcp_private_assert( 0 === $copy_predicate_trap->calls, 'Completed-source predicate must never touch injected collaborators or the database.' );
$GLOBALS['wpdb'] = $copy_predicate_database;
mcp_private_assert( $copy_predicate_before === wp_json_encode( array( $copy_predicate_database->items, $copy_predicate_database->versions, $copy_predicate_database->update_calls, $copy_predicate_database->lock_calls, $copy_predicate_database->release_calls, $uploads->stage_calls, $uploads->process_calls, $writer->create_calls, $writer->update_calls, $media->cancel_calls ) ), 'Predicate cases preserve finalized rows and all existing side-effect counters.' );

$complete_item_id = (int) $complete['item_id'];
$valid_complete_extra = $GLOBALS['wpdb']->items[ $complete_item_id ]['extra_data'];
$tampered_complete_extra = json_decode( $valid_complete_extra, true );
$tampered_complete_extra['mcp_private_import']['trace_id'] = 'flimp_000000000000000000000000';
$GLOBALS['wpdb']->items[ $complete_item_id ]['extra_data'] = json_encode( $tampered_complete_extra );
$tampered_complete = $service->execute( $final_args );
mcp_private_assert( is_wp_error( $tampered_complete ) && 409 === $tampered_complete->get_error_data()['status'] && 1 === $writer->create_calls, 'A completed retry must reprove the exact immutable item marker without another write.' );
$GLOBALS['wpdb']->items[ $complete_item_id ]['extra_data'] = $valid_complete_extra;
$GLOBALS['wpdb']->items[ $complete_item_id ]['visibility'] = 'public';
$drifted_complete_status = $service->execute( array( 'action' => 'status', 'idempotency_key' => $raw_key ) );
mcp_private_assert( ! is_wp_error( $drifted_complete_status ) && 'complete' === $drifted_complete_status['operation_state'] && 'public' === $drifted_complete_status['privacy'], 'A completed status replay must report the current visibility instead of failing after a legitimate owner edit.' );
$GLOBALS['wpdb']->items[ $complete_item_id ]['visibility'] = 'private';
$complete_replay = $service->execute( $stale_finalize_args );
mcp_private_assert( ! is_wp_error( $complete_replay ) && 1 === $writer->create_calls && $complete_replay['item_id'] === $complete['item_id'], 'Finalize replay must avoid duplicate item creation.' );
$status = $service->execute( array( 'action' => 'status', 'idempotency_key' => $raw_key ) );
mcp_private_assert( ! is_wp_error( $status ) && 'complete' === $status['operation_state'] && 'attached' === $status['cleanup_state'] && 'attached' === $status['cover_state'] && false === strpos( json_encode( $status ), 'upload.invalid' ), 'Status must be redacted and report attached cover state.' );
$GLOBALS['wpdb']->items[ $complete_item_id ]['sharing_token'] = 'owner-created-later-share';
$GLOBALS['wpdb']->items[ $complete_item_id ]['status']       = 'draft';
$GLOBALS['wpdb']->items[ $complete_item_id ]['thumbnail_path'] = 'free-library/items/later-owner-cover.jpg';
$preserved_token_status = $service->execute( array( 'action' => 'status', 'idempotency_key' => $raw_key ) );
$preserved_token_finalize = $service->execute( $stale_finalize_args );
mcp_private_assert( ! is_wp_error( $preserved_token_status ) && 'complete' === $preserved_token_status['operation_state'] && ! is_wp_error( $preserved_token_finalize ) && 'complete' === $preserved_token_finalize['operation_state'], 'A completed session replays after the owner drafts the item, shares it or changes its cover.' );
$GLOBALS['wpdb']->items[ $complete_item_id ]['sharing_token'] = null;
$GLOBALS['wpdb']->items[ $complete_item_id ]['status']       = 'publish';
$GLOBALS['wpdb']->items[ $complete_item_id ]['thumbnail_path'] = 'free-library/temp/u8-AbCdEf123456-pdf-cover.jpg';

mcp_private_reset();
$reconcile_uploads                         = new MCP_Private_PDF_Fake_Uploads();
$reconcile_service                         = new Free_Library_MCP_Private_PDF_Import_Service( $reconcile_uploads, new MCP_Private_PDF_Fake_Writer(), new MCP_Private_PDF_Fake_Media() );
$reconcile_preflight                       = $reconcile_service->execute( mcp_private_args( 'preflight' ) );
$reconcile_stage_args                      = mcp_private_args( 'stage' );
$reconcile_stage_args['preflight_receipt'] = $reconcile_preflight['collision_receipt'];
$reconcile_staged                          = $reconcile_service->execute( $reconcile_stage_args );
$reconcile_version_id                      = $reconcile_staged['staged_version_id'];
$GLOBALS['wpdb']->versions[ $reconcile_version_id ]['readiness_status'] = 'ready';
$GLOBALS['wpdb']->versions[ $reconcile_version_id ]['is_encrypted'] = 1;
$reconciled_process = $reconcile_service->execute( array( 'action' => 'process', 'idempotency_key' => $raw_key ) );
mcp_private_assert( ! is_wp_error( $reconciled_process ) && 'processed' === $reconciled_process['operation_state'] && 'not_generated' === $reconciled_process['cover_state'] && 0 === $reconcile_uploads->process_calls, 'A ready provider row with a staged envelope should reconcile without repeating provider processing.' );

$recovery_writer            = new MCP_Private_PDF_Fake_Writer();
$recovery_media             = new MCP_Private_PDF_Fake_Media();
$recovery_service           = new Free_Library_MCP_Private_PDF_Import_Service( $reconcile_uploads, $recovery_writer, $recovery_media );
$processed_metadata         = json_decode( $GLOBALS['wpdb']->versions[ $reconcile_version_id ]['source_metadata'], true );
$processed_envelope         = $processed_metadata['mcp_private_import'];
$GLOBALS['wpdb']->items[30] = array(
	'id'               => 30,
	'author_id'        => 8,
	'title'            => 'A Private PDF',
	'slug'             => 'a-private-pdf',
	'identifier_1'     => '',
	'status'           => 'publish',
	'visibility'       => 'private',
	'content_revision' => 1,
	'sharing_token'    => null,
	'extra_data'       => wp_json_encode(
		array(
			'mcp_private_import' => array(
				'operation_ref'      => $processed_envelope['operation_ref'],
				'trace_id'           => $processed_envelope['trace_id'],
				'intent_fingerprint' => $processed_envelope['intent_fingerprint'],
			),
		)
	),
);
$GLOBALS['wpdb']->versions[ $reconcile_version_id ]['item_id'] = 30;
$recovery_finalize_args                                        = mcp_private_args( 'finalize' );
$recovery_finalize_args['preflight_receipt']                   = $reconcile_preflight['collision_receipt'];
$valid_recovery_extra      = $GLOBALS['wpdb']->items[30]['extra_data'];
$valid_recovery_item       = $GLOBALS['wpdb']->items[30];
$item_recovery_faults      = array(
	'null result'                => array(
		'result'     => null,
		'diagnostic' => false,
	),
	'false result'               => array(
		'result'     => false,
		'diagnostic' => false,
	),
	'diagnostic with empty rows' => array(
		'result'     => array(),
		'diagnostic' => true,
	),
	'non-list rows'              => array(
		'result'     => array( 'item' => (object) $valid_recovery_item ),
		'diagnostic' => false,
	),
	'missing item ID'            => array(
		'result'     => array( (object) array_diff_key( $valid_recovery_item, array( 'id' => true ) ) ),
		'diagnostic' => false,
	),
	'zero item ID'               => array(
		'result'     => array( (object) array_merge( $valid_recovery_item, array( 'id' => 0 ) ) ),
		'diagnostic' => false,
	),
	'noncanonical item ID'       => array(
		'result'     => array( (object) array_merge( $valid_recovery_item, array( 'id' => '030' ) ) ),
		'diagnostic' => false,
	),
	'overflow item ID'           => array(
		'result'     => array( (object) array_merge( $valid_recovery_item, array( 'id' => '999999999999999999999999' ) ) ),
		'diagnostic' => false,
	),
);
$attached_recovery_item_id = $GLOBALS['wpdb']->versions[ $reconcile_version_id ]['item_id'];
$GLOBALS['wpdb']->versions[ $reconcile_version_id ]['item_id'] = 0;
foreach ( $item_recovery_faults as $item_recovery_fault_label => $item_recovery_fault ) {
	$GLOBALS['wpdb']->last_error                      = '';
	$GLOBALS['wpdb']->collision_rows_fault_enabled    = true;
	$GLOBALS['wpdb']->collision_rows_fault_pattern    = 'extra_data LIKE';
	$GLOBALS['wpdb']->collision_rows_fault_result     = $item_recovery_fault['result'];
	$GLOBALS['wpdb']->collision_rows_fault_diagnostic = $item_recovery_fault['diagnostic'];
	$GLOBALS['wpdb']->collision_rows_fault_hits       = 0;
	$item_recovery_preimage                           = wp_json_encode( array( $GLOBALS['wpdb']->items, $GLOBALS['wpdb']->versions ) );
	$item_recovery_stage_calls                        = $reconcile_uploads->stage_calls;
	$item_recovery_process_calls                      = $reconcile_uploads->process_calls;
	$item_recovery_cancel_calls                       = $recovery_media->cancel_calls;
	$item_recovery_create_calls                       = $recovery_writer->create_calls;
	$item_recovery_update_calls                       = $recovery_writer->update_calls;
	$item_recovery_result                             = $recovery_service->execute( $recovery_finalize_args );
	mcp_private_assert( is_wp_error( $item_recovery_result ) && 'mcp_private_import_database_unavailable' === $item_recovery_result->get_error_code() && array( 'status' => 503 ) === $item_recovery_result->get_error_data() && 'The private PDF import could not be completed. Please retry.' === $item_recovery_result->get_error_message() && 0 === $recovery_writer->create_calls, sprintf( 'The %s item-recovery read must fail with the exact redacted database-unavailable result without creating an item (create calls: %d).', $item_recovery_fault_label, $recovery_writer->create_calls ) );
	mcp_private_assert( 1 === $GLOBALS['wpdb']->collision_rows_fault_hits && wp_json_encode( array( $GLOBALS['wpdb']->items, $GLOBALS['wpdb']->versions ) ) === $item_recovery_preimage && $item_recovery_stage_calls === $reconcile_uploads->stage_calls && $item_recovery_process_calls === $reconcile_uploads->process_calls && $item_recovery_cancel_calls === $recovery_media->cancel_calls && $item_recovery_create_calls === $recovery_writer->create_calls && $item_recovery_update_calls === $recovery_writer->update_calls, sprintf( 'The %s item-recovery refusal must preserve stored rows and perform no provider, media or writer work.', $item_recovery_fault_label ) );
}
$GLOBALS['wpdb']->versions[ $reconcile_version_id ]['item_id'] = $attached_recovery_item_id;
$GLOBALS['wpdb']->collision_rows_fault_enabled                 = false;
$GLOBALS['wpdb']->collision_rows_fault_pattern                 = '';
$GLOBALS['wpdb']->collision_rows_fault_diagnostic              = false;
$tampered_recovery_extra                                       = json_decode( $valid_recovery_extra, true );
$tampered_recovery_extra['mcp_private_import']['trace_id']     = 'flimp_000000000000000000000000';
$GLOBALS['wpdb']->items[30]['extra_data']                      = json_encode( $tampered_recovery_extra );
$tampered_recovery = $recovery_service->execute( $recovery_finalize_args );
mcp_private_assert( is_wp_error( $tampered_recovery ) && 409 === $tampered_recovery->get_error_data()['status'], 'Attached-item recovery must authenticate the exact trace and intent marker before completing.' );
$GLOBALS['wpdb']->items[30]['extra_data'] = $valid_recovery_extra;
foreach ( array( 0, 30 ) as $recovery_attachment ) {
	$GLOBALS['wpdb']->versions[ $reconcile_version_id ]['item_id'] = $recovery_attachment;
	$GLOBALS['wpdb']->items[30]['sharing_token']                   = 'existing-recovery-link';
	$recovery_before      = wp_json_encode( array( $GLOBALS['wpdb']->items, $GLOBALS['wpdb']->versions ) );
	$recovery_db_writes   = $GLOBALS['wpdb']->update_calls;
	$recovery_link_result = $recovery_service->execute( $recovery_finalize_args );
	mcp_private_assert( is_wp_error( $recovery_link_result ) && 'mcp_private_import_finalize_verification_failed' === $recovery_link_result->get_error_code() && 409 === $recovery_link_result->get_error_data()['status'], 'Unattached and attached existing-item recovery refuse a present link with the finite verification error.' );
	mcp_private_assert( wp_json_encode( array( $GLOBALS['wpdb']->items, $GLOBALS['wpdb']->versions ) ) === $recovery_before && $recovery_db_writes === $GLOBALS['wpdb']->update_calls && 0 === $recovery_writer->create_calls && 0 === $recovery_writer->update_calls && 0 === $reconcile_uploads->process_calls, 'Link refusal preserves the exact stored link and metadata without writer, provider or database writes.' );
}
$GLOBALS['wpdb']->items[30]['sharing_token'] = null;
$recovered_finalize                          = $recovery_service->execute( $recovery_finalize_args );
mcp_private_assert( ! is_wp_error( $recovered_finalize ) && 'complete' === $recovered_finalize['operation_state'] && 'not_generated' === $recovered_finalize['cover_state'] && 0 === $recovery_writer->create_calls && 0 === $recovery_writer->update_calls, 'An attached no-cover processed session should complete without a duplicate item write.' );
mcp_private_assert( null === $GLOBALS['wpdb']->items[30]['sharing_token'], 'Healthy finalization recovery preserves the existing NULL sharing token.' );

mcp_private_reset();
$cover_recovery_uploads                         = new MCP_Private_PDF_Fake_Uploads();
$cover_recovery_writer                          = new MCP_Private_PDF_Fake_Writer();
$cover_recovery_service                         = new Free_Library_MCP_Private_PDF_Import_Service( $cover_recovery_uploads, $cover_recovery_writer, new MCP_Private_PDF_Fake_Media() );
$cover_recovery_preflight                       = $cover_recovery_service->execute( mcp_private_args( 'preflight' ) );
$cover_recovery_stage_args                      = mcp_private_args( 'stage' );
$cover_recovery_stage_args['preflight_receipt'] = $cover_recovery_preflight['collision_receipt'];
$cover_recovery_staged                          = $cover_recovery_service->execute( $cover_recovery_stage_args );
$cover_recovery_processed                       = $cover_recovery_service->execute(
	array(
		'action'          => 'process',
		'idempotency_key' => $raw_key,
	)
);
$cover_recovery_version_id                      = (int) $cover_recovery_processed['staged_version_id'];
$cover_recovery_metadata                        = json_decode( $GLOBALS['wpdb']->versions[ $cover_recovery_version_id ]['source_metadata'], true );
$cover_recovery_import                          = $cover_recovery_metadata['mcp_private_import'];
$GLOBALS['wpdb']->items[30]                     = array(
	'id'               => 30,
	'author_id'        => 8,
	'title'            => 'A Private PDF',
	'slug'             => 'a-private-pdf',
	'identifier_1'     => '',
	'status'           => 'publish',
	'visibility'       => 'private',
	'content_revision' => 4,
	'thumbnail_path'   => '',
	'sharing_token'    => null,
	'extra_data'       => wp_json_encode(
		array(
			'mcp_private_import' => array(
				'operation_ref'      => $cover_recovery_import['operation_ref'],
				'trace_id'           => $cover_recovery_import['trace_id'],
				'intent_fingerprint' => $cover_recovery_import['intent_fingerprint'],
			),
		)
	),
);
$GLOBALS['wpdb']->versions[ $cover_recovery_version_id ]['item_id'] = 30;
$cover_recovery_finalize_args                                       = mcp_private_args( 'finalize' );
$cover_recovery_finalize_args['preflight_receipt']                  = $cover_recovery_preflight['collision_receipt'];
$GLOBALS['wpdb']->items[30]['sharing_token']                        = 'staged-cover-recovery-link';
$cover_link_before = wp_json_encode( array( $GLOBALS['wpdb']->items, $GLOBALS['wpdb']->versions ) );
$cover_link_writes = $GLOBALS['wpdb']->update_calls;
$cover_link_result = $cover_recovery_service->execute( $cover_recovery_finalize_args );
mcp_private_assert( is_wp_error( $cover_link_result ) && 'mcp_private_import_finalize_verification_failed' === $cover_link_result->get_error_code() && 409 === $cover_link_result->get_error_data()['status'] && wp_json_encode( array( $GLOBALS['wpdb']->items, $GLOBALS['wpdb']->versions ) ) === $cover_link_before && $cover_link_writes === $GLOBALS['wpdb']->update_calls && 0 === $cover_recovery_writer->update_calls && 0 === $cover_recovery_writer->create_calls && 1 === $cover_recovery_uploads->process_calls, 'Attached staged-cover link refusal preserves the token and metadata before cover writer or duplicate provider work.' );
$GLOBALS['wpdb']->items[30]['sharing_token'] = null;
$cover_recovered                             = $cover_recovery_service->execute( $cover_recovery_finalize_args );
mcp_private_assert( ! is_wp_error( $cover_recovered ) && 'complete' === $cover_recovered['operation_state'] && 'attached' === $cover_recovered['cover_state'] && 1 === $cover_recovery_writer->update_calls, 'Attached staged-cover recovery should rerun the full item writer once to finish the cover move.' );
mcp_private_assert( 'free-library/temp/u8-AbCdEf123456-pdf-cover.jpg' === ( $cover_recovery_writer->update_payloads[0]['thumbnail_path'] ?? '' ) && 4 === ( $cover_recovery_writer->update_payloads[0]['expected_revision'] ?? 0 ), 'Cover recovery should bind the exact staged cover to the current item revision and attached version.' );
mcp_private_assert( ! array_key_exists( 'sharing_token', $cover_recovery_writer->update_payloads[0] ) && array( array( null, true ) ) === $cover_recovery_writer->update_server_options, 'Healthy cover recovery omits token input and retains the ordinary update link-preservation option.' );
$cover_recovery_metadata = json_decode( $GLOBALS['wpdb']->versions[ $cover_recovery_version_id ]['source_metadata'], true );
mcp_private_assert( ! isset( $cover_recovery_metadata['staged_preview_path'] ) && false === strpos( json_encode( $cover_recovered ), 'free-library/temp/' ), 'Cover recovery should clear the staged path after protected attachment without exposing it.' );
$cover_recovery_replay = $cover_recovery_service->execute( $cover_recovery_finalize_args );
mcp_private_assert( ! is_wp_error( $cover_recovery_replay ) && 1 === $cover_recovery_writer->update_calls && 'attached' === $cover_recovery_replay['cover_state'], 'Exact attached-cover recovery replay must avoid another item write.' );

mcp_private_reset();
$link_race_uploads                         = new MCP_Private_PDF_Fake_Uploads();
$link_race_writer                          = new MCP_Private_PDF_Fake_Writer();
$link_race_service                         = new Free_Library_MCP_Private_PDF_Import_Service( $link_race_uploads, $link_race_writer, new MCP_Private_PDF_Fake_Media() );
$link_race_preflight                       = $link_race_service->execute( mcp_private_args( 'preflight' ) );
$link_race_stage_args                      = mcp_private_args( 'stage' );
$link_race_stage_args['preflight_receipt'] = $link_race_preflight['collision_receipt'];
$link_race_service->execute( $link_race_stage_args );
$link_race_processed                          = $link_race_service->execute(
	array(
		'action'          => 'process',
		'idempotency_key' => $raw_key,
	)
);
$link_race_metadata                           = $GLOBALS['wpdb']->versions[ $link_race_processed['staged_version_id'] ]['source_metadata'];
$link_race_writes                             = $GLOBALS['wpdb']->update_calls;
$link_race_writer->after_create               = static function ( $id ) {
	$GLOBALS['wpdb']->items[ $id ]['sharing_token'] = 'peer-created-link-after-write';
	++$GLOBALS['wpdb']->items[ $id ]['content_revision'];
};
$link_race_finalize_args                      = mcp_private_args( 'finalize' );
$link_race_finalize_args['preflight_receipt'] = $link_race_preflight['collision_receipt'];
$link_race_result                             = $link_race_service->execute( $link_race_finalize_args );
mcp_private_assert( is_wp_error( $link_race_result ) && 'mcp_private_import_finalize_verification_failed' === $link_race_result->get_error_code() && 409 === $link_race_result->get_error_data()['status'] && 'peer-created-link-after-write' === $GLOBALS['wpdb']->items[10]['sharing_token'] && $link_race_metadata === $GLOBALS['wpdb']->versions[ $link_race_processed['staged_version_id'] ]['source_metadata'] && $link_race_writes === $GLOBALS['wpdb']->update_calls && 1 === $link_race_writer->create_calls && 0 === $link_race_writer->update_calls && 1 === $link_race_uploads->process_calls, 'Finalization refuses a post-writer link race without clearing it, completing metadata or repeating writer/provider work.' );

mcp_private_reset();
$mismatch_uploads = new MCP_Private_PDF_Fake_Uploads();
$mismatch_uploads->response_provider_id = 'drive-other';
$mismatch_service = new Free_Library_MCP_Private_PDF_Import_Service( $mismatch_uploads, new MCP_Private_PDF_Fake_Writer(), new MCP_Private_PDF_Fake_Media() );
$mismatch_preflight = $mismatch_service->execute( mcp_private_args( 'preflight' ) );
$mismatch_stage_args = mcp_private_args( 'stage' );
$mismatch_stage_args['preflight_receipt'] = $mismatch_preflight['collision_receipt'];
$mismatch_staged = $mismatch_service->execute( $mismatch_stage_args );
$mismatch_result = $mismatch_service->execute( array( 'action' => 'process', 'idempotency_key' => $raw_key ) );
mcp_private_assert( is_wp_error( $mismatch_result ) && 409 === $mismatch_result->get_error_data()['status'] && 1 === $mismatch_uploads->process_calls, 'A promoted provider ID mismatch between the response and exact row must fail closed after provider processing.' );

mcp_private_reset();
$missing_id_uploads = new MCP_Private_PDF_Fake_Uploads();
$missing_id_uploads->omit_processed_provider_id = true;
$missing_id_service = new Free_Library_MCP_Private_PDF_Import_Service( $missing_id_uploads, new MCP_Private_PDF_Fake_Writer(), new MCP_Private_PDF_Fake_Media() );
$missing_id_preflight = $missing_id_service->execute( mcp_private_args( 'preflight' ) );
$missing_id_stage_args = mcp_private_args( 'stage' );
$missing_id_stage_args['preflight_receipt'] = $missing_id_preflight['collision_receipt'];
$missing_id_service->execute( $missing_id_stage_args );
$missing_id_result = $missing_id_service->execute( array( 'action' => 'process', 'idempotency_key' => $raw_key ) );
mcp_private_assert( is_wp_error( $missing_id_result ) && 502 === $missing_id_result->get_error_data()['status'], 'A successful provider response without a nonempty scalar promoted ID must fail closed.' );

$corrupt_metadata = json_decode( $GLOBALS['wpdb']->versions[ $reconcile_version_id ]['source_metadata'], true );
$corrupt_metadata['mcp_private_import']['schema_version'] = 2;
$GLOBALS['wpdb']->versions[ $reconcile_version_id ]['source_metadata'] = json_encode( $corrupt_metadata );
$corrupt_status = $recovery_service->execute( array( 'action' => 'status', 'idempotency_key' => $raw_key ) );
mcp_private_assert( is_wp_error( $corrupt_status ) && 409 === $corrupt_status->get_error_data()['status'], 'Unknown durable envelope versions must fail closed.' );

mcp_private_reset();
$GLOBALS['wpdb']->items[19] = array( 'id' => 19, 'author_id' => 8, 'title' => 'Different title', 'slug' => 'different-title', 'identifier_1' => '', 'status' => 'publish', 'visibility' => 'private', 'item_author' => '', 'extra_data' => '{}' );
$GLOBALS['wpdb']->relationships[] = array( 'id' => 1, 'item_id' => 19, 'author_id' => 1, 'display_name' => '' );
$author_collision_service = new Free_Library_MCP_Private_PDF_Import_Service( new MCP_Private_PDF_Fake_Uploads(), new MCP_Private_PDF_Fake_Writer(), new MCP_Private_PDF_Fake_Media() );
$author_collision = $author_collision_service->execute( mcp_private_args( 'preflight' ) );
mcp_private_assert( ! is_wp_error( $author_collision ) && 1 === $author_collision['collision_count'] && array( 'author_set' ) === $author_collision['candidates'][0]['reasons'], 'Collision preflight must compare a requested name against the canonical relationship author set.' );

foreach ( array( 'native true' => true, 'float' => 1.0, 'leading zero' => '01' ) as $strict_id_label => $strict_id_value ) {
	foreach ( array( 'author_id', 'network_user_id' ) as $strict_id_field ) {
		mcp_private_reset();
		$strict_id_args = mcp_private_args( 'preflight' );
		$strict_author  = array( 'name' => 'Author' );
		if ( 'network_user_id' === $strict_id_field ) {
			$strict_author['type'] = 'network';
		}
		$strict_author[ $strict_id_field ] = $strict_id_value;
		$strict_id_args['item']['authors'] = array( $strict_author );
		$strict_id_service = new Free_Library_MCP_Private_PDF_Import_Service( new MCP_Private_PDF_Fake_Uploads(), new MCP_Private_PDF_Fake_Writer(), new MCP_Private_PDF_Fake_Media() );
		$strict_id_result  = $strict_id_service->execute( $strict_id_args );
		mcp_private_assert( is_wp_error( $strict_id_result ) && ( 'author_id' === $strict_id_field ? 'mcp_private_import_author_id_invalid' : 'mcp_private_import_network_author_invalid' ) === $strict_id_result->get_error_code() && 400 === $strict_id_result->get_error_data()['status'], 'The ' . $strict_id_label . ' ' . $strict_id_field . ' must be rejected instead of coerced.' );
	}
}
mcp_private_reset();
$canonical_id_args = mcp_private_args( 'preflight' );
$canonical_id_args['item']['authors'] = array( array( 'author_id' => '1' ) );
$canonical_id_service = new Free_Library_MCP_Private_PDF_Import_Service( new MCP_Private_PDF_Fake_Uploads(), new MCP_Private_PDF_Fake_Writer(), new MCP_Private_PDF_Fake_Media() );
mcp_private_assert( ! is_wp_error( $canonical_id_service->execute( $canonical_id_args ) ), 'A canonical decimal-string author ID must remain accepted.' );

mcp_private_reset();
$GLOBALS['wpdb']->items[21] = array( 'id' => 21, 'author_id' => 8, 'title' => 'Another item', 'slug' => 'another-item', 'identifier_1' => 'ISBN 978-0-306-40615-7', 'status' => 'publish', 'visibility' => 'private', 'item_author' => '', 'extra_data' => '{}' );
$formatted_isbn_args = mcp_private_args( 'preflight' );
$formatted_isbn_args['item']['identifier_1'] = '9780306406157';
$formatted_isbn_service = new Free_Library_MCP_Private_PDF_Import_Service( new MCP_Private_PDF_Fake_Uploads(), new MCP_Private_PDF_Fake_Writer(), new MCP_Private_PDF_Fake_Media() );
$formatted_isbn = $formatted_isbn_service->execute( $formatted_isbn_args );
mcp_private_assert( ! is_wp_error( $formatted_isbn ) && 1 === $formatted_isbn['collision_count'] && in_array( 'isbn', $formatted_isbn['candidates'][0]['reasons'], true ), 'A formatted stored ISBN must reach the exact PHP comparison.' );

mcp_private_reset();
$GLOBALS['wpdb']->items[19] = array(
	'id'           => 19,
	'author_id'    => 8,
	'title'        => 'A Private PDF',
	'slug'         => 'a-private-pdf',
	'identifier_1' => '',
	'status'       => 'publish',
	'visibility'   => 'private',
	'item_author'  => 'Author',
	'extra_data'   => '{}',
);

$text_only_collision_service = new Free_Library_MCP_Private_PDF_Import_Service( new MCP_Private_PDF_Fake_Uploads(), new MCP_Private_PDF_Fake_Writer(), new MCP_Private_PDF_Fake_Media() );
$text_only_collision         = $text_only_collision_service->execute( mcp_private_args( 'preflight' ) );
mcp_private_assert( ! is_wp_error( $text_only_collision ) && 1 === $text_only_collision['collision_count'] && array( 'slug', 'title' ) === $text_only_collision['candidates'][0]['reasons'], 'Derived author text never substitutes for missing canonical relationships during duplicate comparison.' );

mcp_private_reset();
$collision_row = array( 'id' => 20, 'author_id' => 99, 'title' => 'A Private PDF', 'slug' => 'a-private-pdf', 'identifier_1' => '', 'status' => 'trash', 'visibility' => 'private', 'item_author' => 'Other Author', 'extra_data' => '{}' );
$GLOBALS['wpdb']->items[20] = $collision_row;
$collision_service = new Free_Library_MCP_Private_PDF_Import_Service( new MCP_Private_PDF_Fake_Uploads(), new MCP_Private_PDF_Fake_Writer(), new MCP_Private_PDF_Fake_Media() );
$collision_preflight = $collision_service->execute( mcp_private_args( 'preflight' ) );
mcp_private_assert( ! is_wp_error( $collision_preflight ) && 1 === $collision_preflight['collision_count'] && true === $collision_preflight['candidates'][0]['redacted'] && ! isset( $collision_preflight['candidates'][0]['id'] ), 'Inaccessible trash collisions must be reported with reasons but without identifiers.' );
$GLOBALS['wpdb']->items[20]['author_id'] = get_current_user_id();
$owner_denied_collision = $collision_service->execute( mcp_private_args( 'preflight' ) );
mcp_private_assert( ! is_wp_error( $owner_denied_collision ) && true === $owner_denied_collision['candidates'][0]['redacted'] && ! isset( $owner_denied_collision['candidates'][0]['id'] ), 'Ownership and editorial authority must not override a denied item policy.' );
$GLOBALS['mcp_private_candidate_access'] = true;
$allowed_collision = $collision_service->execute( mcp_private_args( 'preflight' ) );
mcp_private_assert( ! is_wp_error( $allowed_collision ) && false === $allowed_collision['candidates'][0]['redacted'] && 20 === $allowed_collision['candidates'][0]['id'], 'Canonical item policy must permit collision details when access is allowed.' );
$GLOBALS['mcp_private_candidate_policy_throws'] = true;
$unavailable_collision = $collision_service->execute( mcp_private_args( 'preflight' ) );
mcp_private_assert( ! is_wp_error( $unavailable_collision ) && true === $unavailable_collision['candidates'][0]['redacted'] && ! isset( $unavailable_collision['candidates'][0]['id'] ), 'An unavailable item policy must redact collision details even for an owner/editor.' );
unset( $GLOBALS['mcp_private_candidate_access'], $GLOBALS['mcp_private_candidate_policy_throws'] );
$GLOBALS['wpdb']->items[20] = $collision_row;
$warning_args = mcp_private_args( 'stage' );
$warning_args['preflight_receipt'] = $collision_preflight['collision_receipt'];
$warning = $collision_service->execute( $warning_args );
mcp_private_assert( ! is_wp_error( $warning ) && true === $warning['collision_warning'] && false === $warning['write_performed'], 'Collision warning must be structured and write-free.' );

$drift_args = mcp_private_args( 'stage' );
$drift_args['preflight_receipt'] = $preflight['collision_receipt'];
$drift = $collision_service->execute( $drift_args );
mcp_private_assert( is_wp_error( $drift ) && 409 === $drift->get_error_data()['status'], 'A stale preflight receipt must conflict before provider I/O.' );

mcp_private_reset();
$comp_uploads = new MCP_Private_PDF_Fake_Uploads();
$comp_media = new MCP_Private_PDF_Fake_Media();
$comp_service = new Free_Library_MCP_Private_PDF_Import_Service( $comp_uploads, new MCP_Private_PDF_Fake_Writer(), $comp_media );
$comp_preflight = $comp_service->execute( mcp_private_args( 'preflight' ) );
$GLOBALS['wpdb']->fail_metadata_update = true;
$comp_args = mcp_private_args( 'stage' );
$comp_args['preflight_receipt'] = $comp_preflight['collision_receipt'];
$comp_result = $comp_service->execute( $comp_args );
mcp_private_assert( is_wp_error( $comp_result ) && 1 === $comp_media->cancel_calls, 'Metadata persistence failure must compensate the provider-owned staged row.' );

$schema = Free_Library_MCP_Private_PDF_Import_Service::tool_schema();
$stage_branch = $schema['oneOf'][1];
mcp_private_assert( in_array( 'preflight_receipt', $stage_branch['required'], true ) && 'stage' === $stage_branch['properties']['action']['const'], 'The schema must require the staged preflight contract and constrain its action.' );
mcp_private_assert( ! isset( $schema['oneOf'][2]['properties']['item'] ) && ! isset( $schema['oneOf'][4]['properties']['file'] ), 'Process and status schemas must reject item/file payloads rather than merely relying on runtime validation.' );
$structured_branches = array();
foreach ( $schema['$defs']['author_identity']['anyOf'] as $identity_branch ) {
	if ( isset( $identity_branch['required'] ) && in_array( 'first_name', $identity_branch['required'], true ) ) {
		$structured_branches[] = $identity_branch;
	}
}
mcp_private_assert( 1 === count( $structured_branches ) && in_array( 'is_structured', $structured_branches[0]['required'], true ) && true === $structured_branches[0]['properties']['is_structured']['const'], 'The published schema must require is_structured for name components.' );
mcp_private_assert( array( 'author_id', 'role', 'display_name' ) === array_keys( $schema['$defs']['author_reference']['properties'] ), 'The author_id schema branch must advertise only fields the runtime accepts.' );

// The private-import envelope format is pinned: the receipt and ciphertext
// below were produced by the pre-extraction code (main 63b28873) under the
// fixture salts defined at the top of this file. They guard future refactors.
$envelope_service = new Free_Library_MCP_Private_PDF_Import_Service();
$envelope_secret  = ( new ReflectionMethod( 'Free_Library_MCP_Private_PDF_Import_Service', 'site_secret' ) )->invoke( $envelope_service );
$envelope_codec   = new Free_Library_MCP_Private_PDF_Envelope( $envelope_secret );
$pinned_envelope  = array(
    'schema_version'     => 1,
    'operation_ref'      => str_repeat( 'a', 64 ),
    'trace_id'           => 'flimp_0123456789abcdef01234567',
    'intent_fingerprint' => str_repeat( 'b', 64 ),
    'created_at_gmt'     => '2026-01-02 03:04:05',
    'collision_receipt'  => str_repeat( 'c', 64 ),
    'lifecycle'          => 'staged',
    'authority_receipt'  => '65c74248f075409bee5f81582c1725f5162dcd94679baa58e6ae075a3a28f7e5',
);
$validated_envelope = $envelope_codec->validate( $pinned_envelope );
mcp_private_assert( is_array( $validated_envelope ) && $pinned_envelope['authority_receipt'] === $validated_envelope['authority_receipt'], 'The pinned HMAC authority receipt must still validate the stored envelope.' );
$pinned_cipher = array(
    'ciphertext' => 'ieXGhjxr9D7PvakzB6W9wLdMDJNpp4n8+DbUl7k6o3y7DMMxbB35XdD1gA68VWP7dPFKcq+BBrU27RxDXg==',
    'nonce'      => 'AzQhWBHTh29P9ACK',
    'tag'        => 'pcaoxWUZDlr1xKd5VQgVtA==',
);
mcp_private_assert( 'https://drive.example.test/upload/session?token=fixture-token' === $envelope_codec->decrypt_url( $pinned_cipher ), 'The pinned AES-GCM ciphertext must still decrypt to the original upload URL.' );
$tampered_envelope = $pinned_envelope;
$tampered_envelope['authority_receipt'] = str_repeat( '0', 64 );
mcp_private_assert( is_wp_error( $envelope_codec->validate( $tampered_envelope ) ), 'A changed authority receipt must still be refused.' );

fwrite( STDOUT, "MCP private PDF import service tests passed.\n" );

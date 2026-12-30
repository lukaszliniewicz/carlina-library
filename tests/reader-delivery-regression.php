<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}
define( 'AUTH_SALT', 'free-library-reader-regression-salt' );
define( 'MB_IN_BYTES', 1048576 );

const READER_DELIVERY_STREAM_TIMEOUT_SECONDS = 5.0;

final class WP_Error {
    private $code;
    private $data;

    public function __construct( $code, $message = '', $data = array() ) {
        $this->code = $code;
        $this->data = $data;
    }

    public function get_error_code() {
        return $this->code;
    }

    public function get_error_data() {
        return $this->data;
    }
}

final class WP_REST_Response {
    public $data;
    public $status;
    private $headers = array();

    public function __construct( $data, $status = 200 ) {
        $this->data = $data;
        $this->status = $status;
    }

    public function header( $key, $value, $replace = true ) {
        if ( $replace || ! isset( $this->headers[ $key ] ) ) {
            $this->headers[ $key ] = $value;
        }
    }

    public function get_headers() {
        return $this->headers;
    }
}

final class WP_REST_Server {
    const READABLE = 'READABLE';
}

final class Reader_Delivery_Request implements ArrayAccess {
    private $route;
    private $params;

    public function __construct( array $route, array $params = array() ) {
        $this->route = $route;
        $this->params = $params;
    }

    public function get_param( $name ) {
        return $this->params[ $name ] ?? null;
    }

    #[\ReturnTypeWillChange]
    public function offsetExists( $offset ) {
        return array_key_exists( $offset, $this->route );
    }

    #[\ReturnTypeWillChange]
    public function offsetGet( $offset ) {
        return $this->route[ $offset ] ?? null;
    }

    #[\ReturnTypeWillChange]
    public function offsetSet( $offset, $value ) {
        $this->route[ $offset ] = $value;
    }

    #[\ReturnTypeWillChange]
    public function offsetUnset( $offset ) {
        unset( $this->route[ $offset ] );
    }
}

final class Reader_Delivery_WPDB {
    public $queries = array();
    public $prepared = array();
    public $last_error = '';
    public $version_row_failure = '';
    public $item_row_failure = '';

    /** No file here was made by machine. */
    public function get_results($query, $output = null) {
        return array();
    }

	/**
	 * Native results for the existing exact media-version reader.
	 *
	 * @var list<stdClass>
	 */
	public array $last_result = array();

    public function prepare( $query, ...$args ) {
        $this->prepared[] = array( 'query' => $query, 'args' => $args );
        $index = 0;

		return preg_replace_callback(
			'/%[di]/',
			static function ( array $placeholder ) use ( $args, &$index ) {
				$value = $args[ $index++ ] ?? 0;
				return '%i' === $placeholder[0] ? '`' . str_replace( '`', '``', (string) $value ) . '`' : (string) (int) $value;
			},
			$query
		);
    }

	/**
	 * Model only the shared helper's exact native version query protocol.
	 *
	 * @param string $query Prepared media-version query.
	 * @return int|false Native row count or failed read.
	 */
	public function query( string $query ) {
		if ( 1 !== preg_match( '/\ASELECT \* FROM `?wp_free_library_(?:item_versions|items)`? WHERE id = [0-9]+(?: FOR UPDATE)?\z/', $query ) ) {
			$this->last_error = 'unexpected reader fixture native query';
			return false;
		}
		$row = $this->get_row( $query );
		if ( '' !== $this->last_error ) {
			return false;
		}
		$this->last_result = null === $row ? array() : array( $row );
		return count( $this->last_result );
	}

    public function get_row( $query ) {
        $this->last_error = '';
        $this->queries[] = $query;

        if ( false !== strpos( $query, 'wp_free_library_item_versions' ) && preg_match( '/WHERE id = (\d+)/', $query, $match ) ) {
            if ( '' !== $this->version_row_failure ) {
                $this->last_error = 'private reader version SQL detail';
                return 'partial' === $this->version_row_failure ? (object) array( 'item_id' => 41 ) : null;
            }
            return $GLOBALS['reader_delivery_versions'][ (int) $match[1] ] ?? null;
        }

        if ( false !== strpos( $query, 'wp_free_library_items' ) && preg_match( '/WHERE id = (\d+)/', $query, $match ) ) {
            if ( '' !== $this->item_row_failure ) {
                $this->last_error = 'private reader item SQL detail';
                return 'partial' === $this->item_row_failure ? (object) array( 'id' => (int) $match[1] ) : null;
            }
            return $GLOBALS['reader_delivery_items'][ (int) $match[1] ] ?? null;
        }

        return null;
    }
}

final class Free_Library_REST_API {
    public static function instance() {
        return new self();
    }

    public function get_namespace() {
        return 'free-library/v1';
    }
}

final class Free_Library_Database {
	/**
	 * Select only a failed optional-navigation schema probe.
	 *
	 * @var bool
	 */
	public static bool $toc_probe_failed = false;

    public static function instance() {
        return new self();
    }

    public function get_table_name( $name ) {
        return 'wp_free_library_' . $name;
    }

	/**
	 * This fixture deliberately has no installed TOC table.
	 *
	 * @return array<string,bool>
	 */
	public function version_toc_schema_status() {
		return array(
			'table'        => false,
			'columns'      => false,
			'primary_key'  => false,
			'ready'        => false,
			'probe_failed' => self::$toc_probe_failed,
		);
	}
}

final class Free_Library_Local_Storage {
    public static function is_protected_reference( $reference ) {
        return is_string( $reference ) && 0 === strpos( $reference, 'private://' );
    }

    public function get_path( $reference ) {
        $GLOBALS['reader_delivery_protected_path_checks']++;

        return $GLOBALS['reader_delivery_protected_paths'][ $reference ] ?? '';
    }
}

final class Free_Library_Item_Read_Service {
    public function get_item_media_context( $item_id, $share_token = '' ) {
        $GLOBALS['reader_delivery_item_read_calls']++;
        $GLOBALS['reader_delivery_item_read_tokens'][] = (string) $share_token;

        return $GLOBALS['reader_delivery_item_read_result'];
    }
}

final class Reader_Delivery_Drive_Details {
    private $size;

    public function __construct( $size ) {
        $this->size = (int) $size;
    }

    public function getSize() {
        return $this->size;
    }
}

final class Reader_Delivery_Drive_Stream {
    private $content;
    private $position = 0;
    private $fault;
    public $closed = false;
    public $read_sizes = array();

    public function __construct( $content, $fault = '' ) {
        $this->content = (string) $content;
        $this->fault = (string) $fault;
    }

    public function read( $length ) {
        if ( 'read_exception' === $this->fault ) {
            throw new RuntimeException( 'Synthetic stream read failure.' );
        }
        $length = max( 0, (int) $length );
        $this->read_sizes[] = $length;
        $chunk = substr( $this->content, $this->position, $length );
        $this->position += strlen( $chunk );
		if ( 'delayed_eof' === $this->fault && '' === $chunk && $this->position >= strlen( $this->content ) ) {
			$this->fault = 'delayed_eof_observed';
		}

        return $chunk;
    }

    public function eof() {
		if ( 'delayed_eof' === $this->fault ) {
			return false;
		}
		if ( 'delayed_eof_observed' === $this->fault ) {
			return true;
		}

        return $this->position >= strlen( $this->content );
    }

    public function close() {
        $this->closed = true;
    }
}

final class Free_Library_Google_Drive_API {
    public static function instance() {
        $GLOBALS['reader_delivery_drive_instance_calls']++;

        return new self();
    }

    public function is_authorized() {
        $GLOBALS['reader_delivery_drive_authorization_checks']++;

        return (bool) $GLOBALS['reader_delivery_drive_authorized'];
    }

    public function get_file_details( $file_id, $fields ) {
        unset( $file_id, $fields );
        $GLOBALS['reader_delivery_drive_details_calls']++;
        if ( ! empty( $GLOBALS['reader_delivery_drive_details_fail'] ) ) {
            return new WP_Error( 'details_failed', 'Synthetic metadata failure.' );
        }
        $size = filesize( $GLOBALS['reader_delivery_drive_fixture'] );

        return false === $size ? new WP_Error( 'details_failed', 'Synthetic metadata failure.' ) : new Reader_Delivery_Drive_Details( $size );
    }

    public function open_file_stream( $file_id, $start = null, $end = null ) {
        unset( $file_id );
        $GLOBALS['reader_delivery_drive_open_calls']++;
        $GLOBALS['reader_delivery_drive_requested_range'] = array( $start, $end );
        $content = file_get_contents( $GLOBALS['reader_delivery_drive_fixture'] );
        $fault = (string) $GLOBALS['reader_delivery_drive_fault'];
        if ( 'length_drift' === $fault ) {
            // Simulate the provider object growing after get_file_details()
            // returned the earlier metadata size.
            $content .= 'X';
        }
        $size = strlen( $content );
        $expected_status = null === $start ? 200 : 206;
        $expected_start = null === $start ? 0 : (int) $start;
        $expected_end = null === $end ? $size - 1 : (int) $end;
        $expected_length = max( 0, $expected_end - $expected_start + 1 );
        $body = substr( $content, $expected_start, $expected_length );
        $status = $expected_status;
        $reported_length = $expected_length;
        $reported_range = 206 === $expected_status ? 'bytes ' . $expected_start . '-' . $expected_end . '/' . $size : '';

        if ( 'status' === $fault ) {
            $status = 200 === $expected_status ? 206 : 200;
        } elseif ( 'length' === $fault ) {
            $reported_length = max( 0, $expected_length - 1 );
        } elseif ( 'content_range' === $fault ) {
            $reported_range = 'bytes ' . ( $expected_start + 1 ) . '-' . $expected_end . '/' . $size;
        } elseif ( 'truncated' === $fault && '' !== $body ) {
            $body = substr( $body, 0, -1 );
        } elseif ( 'overrun' === $fault ) {
            $body .= 'X';
        } elseif ( 'invalid' === $fault ) {
            return array( 'status' => $status, 'content_length' => $reported_length, 'content_range' => $reported_range, 'stream' => new stdClass() );
        }

        $stream = new Reader_Delivery_Drive_Stream( $body, $fault );
        $GLOBALS['reader_delivery_drive_stream'] = $stream;

        return array(
            'status' => $status,
            'content_length' => $reported_length,
            'content_range' => $reported_range,
            'stream' => $stream,
        );
    }

    public function download_file_content( $file_id ) {
        unset( $file_id );
        $GLOBALS['reader_delivery_drive_download_calls']++;
        $content = file_get_contents( $GLOBALS['reader_delivery_drive_fixture'] );

        return false === $content ? new WP_Error( 'download_failed', 'Synthetic download failure.' ) : $content;
    }
}

function __( $text, $domain = null ) {
    return $text;
}

function is_wp_error( $value ) {
    return $value instanceof WP_Error;
}

function sanitize_key( $value ) {
    return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) );
}

function sanitize_text_field( $value ) {
    return trim( (string) $value );
}

function sanitize_file_name( $value ) {
    return preg_replace( '/[^A-Za-z0-9._-]/', '-', (string) $value );
}

function wp_unslash( $value ) {
    return $value;
}

function wp_normalize_path( $value ) {
    return str_replace( '\\', '/', (string) $value );
}

function free_library_decrypt( $data ) {
    $GLOBALS['reader_delivery_decrypt_calls']++;

    return array_key_exists( 'reader_delivery_decrypted_content', $GLOBALS )
        ? $GLOBALS['reader_delivery_decrypted_content']
        : $data;
}

function trailingslashit( $value ) {
    return rtrim( (string) $value, '/\\' ) . '/';
}

function wp_upload_dir() {
    return array( 'basedir' => $GLOBALS['reader_delivery_upload_basedir'] );
}

function get_attached_file( $attachment_id ) {
    return $GLOBALS['reader_delivery_attachments'][ (int) $attachment_id ] ?? '';
}

function apply_filters( $hook, $value ) {
    if ( 'free_library_media_capability_ttl' === $hook ) {
        $GLOBALS['reader_delivery_capability_issue_calls']++;
    }

    if ( 'free_library_max_buffered_reader_bytes' === $hook && null !== $GLOBALS['reader_delivery_buffer_max'] ) {
        return (int) $GLOBALS['reader_delivery_buffer_max'];
    }

    return $value;
}

function get_current_user_id() {
    if ( ! empty( $GLOBALS['reader_delivery_expect_policy_principal'] ) ) {
        $GLOBALS['reader_delivery_principal_reads']++;
        $GLOBALS['reader_delivery_expect_policy_principal'] = false;
    }

    return (int) $GLOBALS['reader_delivery_current_user'];
}
function is_user_logged_in() { return (int) $GLOBALS['reader_delivery_current_user'] > 0; }
/**
 * Resolve the fixture's one real named account without changing its session.
 *
 * @param int $user_id Explicit principal identifier.
 * @return stdClass|false
 */
function get_userdata( $user_id ) {
	return 17 === $user_id ? (object) array( 'ID' => 17 ) : false;
}
/**
 * Resolve the fixture account's current editorial role without rebinding it.
 *
 * @param int    $user_id Explicit principal identifier.
 * @param string $capability Requested WordPress capability.
 * @return bool
 */
function user_can( $user_id, $capability ) {
	return 17 === $user_id && in_array( $capability, array( 'edit_others_posts', 'manage_options' ), true ) && ! empty( $GLOBALS['reader_delivery_editor'] );
}
function wp_create_nonce( $action ) {
    if ( 'wp_rest' !== $action ) throw new RuntimeException( 'Unexpected reader nonce action.' );
    return 'synthetic-reader-nonce-' . (int) $GLOBALS['reader_delivery_current_user'];
}
function get_option( $name, $default = false ) { unset( $name ); return $default; }
function wp_salt( $scheme ) { return 'free-library-reader-regression-salt-' . $scheme; }
function get_transient( $key ) { return $GLOBALS['reader_delivery_transients'][ $key ] ?? false; }
function set_transient( $key, $value, $expiration ) {
    $GLOBALS['reader_delivery_transient_writes'][] = array( $key, $value, $expiration );
    $GLOBALS['reader_delivery_transients'][ $key ] = $value;
    return true;
}
function delete_transient( $key ) {
    unset( $GLOBALS['reader_delivery_transients'][ $key ] );
    return true;
}

function wp_json_encode( $value ) {
    return json_encode( $value, JSON_UNESCAPED_SLASHES );
}

function rest_url( $path ) {
    return 'https://library.invalid/wp-json/' . ltrim( (string) $path, '/' );
}

function add_query_arg( $key, $value, $url ) {
    return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . rawurlencode( (string) $key ) . '=' . rawurlencode( (string) $value );
}

function register_rest_route( $namespace, $route, $definitions ) {
    $GLOBALS['reader_delivery_registered_routes'][] = array(
        'namespace' => $namespace,
        'route' => $route,
        'definitions' => $definitions,
    );
}

function free_library_get_request_share_token( $request ) {
    $token = trim( (string) $request->get_param( 'share_token' ) );
    $GLOBALS['reader_delivery_access_tokens'][] = $token;
    return $token;
}

require_once __DIR__ . '/fixtures/audio-format-helper.php';

/**
 * Stand-in for the helper that names the format of contents.
 *
 * This suite loads the reader controller without the plugin helper
 * bootstrap, so the finite mapping is repeated here for the delivery paths
 * under test; the real helper has its own contract test.
 *
 * @param object $version Version row.
 * @return string Reader format.
 */
function free_library_reader_format_for_version( $version ) {
    $file_type  = strtolower( trim( (string) ( $version->file_type ?? '' ) ) );
    $extension  = strtolower( pathinfo( (string) ( $version->original_filename ?? '' ), PATHINFO_EXTENSION ) );
    $candidates = array_filter( array( $file_type, $extension ) );
    foreach ( $candidates as $candidate ) {
        if ( in_array( $candidate, array( 'pdf', 'application/pdf' ), true ) ) {
            return 'pdf';
        }
        if ( in_array( $candidate, array( 'epub', 'application/epub+zip', 'application/x-epub+zip' ), true ) ) {
            return 'epub';
        }
    }
    return '';
}
function free_library_reader_stored_format_for_version( $version ) {
	return free_library_reader_format_for_version( $version );
}
function free_library_contents_format_for_version( $version ) {
	return free_library_reader_format_for_version( $version );
}

/**
 * Capture the existing reader admission with its explicit issuing principal.
 *
 * @param object $item Current item.
 * @param array  $params Unused editing parameters.
 * @param int    $user_id Explicit principal, or zero for the ordinary request.
 * @return bool
 */
function free_library_user_can_edit_item( $item, $params = array(), $user_id = 0 ) {
	unset( $item, $params );
	++$GLOBALS['reader_delivery_edit_checks'];
	$GLOBALS['reader_delivery_edit_principals'][] = $user_id;
	return (bool) $GLOBALS['reader_delivery_editor'];
}

function free_library_is_editor_or_admin() {
    $GLOBALS['reader_delivery_access_checks']++;
    $GLOBALS['reader_delivery_access_operations'][] = 'canonical';
    $GLOBALS['reader_delivery_expect_policy_principal'] = true;
    return (bool) $GLOBALS['reader_delivery_editor'];
}

function status_header( $status ) {
    $GLOBALS['reader_delivery_last_status'] = (int) $status;
}

function nocache_headers() {}
function esc_html__( $text, $domain = null ) { return $text; }

function reader_delivery_assert( $condition, $label, $count = true ) {
    if ( ! $condition ) {
        fwrite( STDERR, 'FAIL: ' . $label . "\n" );
        exit( 1 );
    }

    if ( $count ) {
        $GLOBALS['reader_delivery_assertions']++;
    }
}

function reader_delivery_item( array $overrides = array() ) {
    return (object) array_merge( array(
        'id' => 41,
        'status' => 'publish',
        'visibility' => 'public',
        'access_level' => 'default',
        'sharing_token' => 'synthetic-reader-share-token',
        'content_revision' => 7,
        'date_modified' => '2026-08-12 12:00:00',
        'lms_mode' => 0,
        'title' => 'Reader fixture',
        'language_code' => 'en',
    ), $overrides );
}

function reader_delivery_version( array $overrides = array() ) {
    return (object) array_merge( array(
        'id' => 111,
        'item_id' => 41,
        'readiness_status' => 'ready',
        'file_type' => 'application/pdf',
        'source_type' => 'local_file',
        'source_value' => '../outside.pdf',
        'is_encrypted' => 0,
        'original_filename' => 'reader-fixture.pdf',
        'language_code' => 'en',
        'variant_label' => '',
        'version_role' => 'main',
        'is_primary' => 1,
    ), $overrides );
}

function reader_delivery_item_response( $item ) {
    return array(
        'id' => (int) $item->id,
        'title' => (string) $item->title,
        'slug' => 'reader-fixture',
        'visibility' => (string) $item->visibility,
        'can_share' => false,
        'can_edit' => false,
        'permalink' => 'https://library.invalid/reader-fixture',
        'authors_full' => array(),
        'date_display' => '',
        'publisher' => '',
        'identifier_1' => '',
        'identifier_2' => '',
        'language_code' => (string) ( $item->language_code ?? '' ),
        'versions' => array_values( array_map( static function( $version ) {
            return (array) $version;
        }, $GLOBALS['reader_delivery_versions'] ?? array() ) ),
    );
}

function reader_delivery_reset( $item = null, $version = null ) {
    $item = $item ?: reader_delivery_item();
    $version = $version ?: reader_delivery_version();

    $GLOBALS['reader_delivery_items'] = array( (int) $item->id => $item );
    $GLOBALS['reader_delivery_versions'] = array( (int) $version->id => $version );
    $GLOBALS['reader_delivery_item_read_result'] = reader_delivery_item_response( $item );
    $GLOBALS['reader_delivery_registered_routes'] = array();
    $GLOBALS['reader_delivery_access_checks'] = 0;
    $GLOBALS['reader_delivery_access_operations'] = array();
    $GLOBALS['reader_delivery_access_tokens'] = array();
    $GLOBALS['reader_delivery_edit_checks'] = 0;
	$GLOBALS['reader_delivery_edit_principals']            = array();
    $GLOBALS['reader_delivery_editor'] = false;
    $GLOBALS['reader_delivery_access_override'] = null;
    $GLOBALS['reader_delivery_item_read_calls'] = 0;
    $GLOBALS['reader_delivery_item_read_tokens'] = array();
    $GLOBALS['reader_delivery_protected_path_checks'] = 0;
    $GLOBALS['reader_delivery_protected_paths'] = array();
    $GLOBALS['reader_delivery_attachments'] = array();
    $GLOBALS['reader_delivery_drive_instance_calls'] = 0;
    $GLOBALS['reader_delivery_drive_authorization_checks'] = 0;
    $GLOBALS['reader_delivery_drive_authorized'] = false;
    $GLOBALS['reader_delivery_drive_details_calls'] = 0;
    $GLOBALS['reader_delivery_drive_details_fail'] = false;
    $GLOBALS['reader_delivery_transients'] = array();
    $GLOBALS['reader_delivery_transient_writes'] = array();
    $GLOBALS['reader_delivery_drive_open_calls'] = 0;
    $GLOBALS['reader_delivery_drive_download_calls'] = 0;
    $GLOBALS['reader_delivery_drive_fixture'] = '';
    $GLOBALS['reader_delivery_drive_fault'] = '';
    $GLOBALS['reader_delivery_drive_stream'] = null;
    $GLOBALS['reader_delivery_drive_requested_range'] = array( null, null );
    $GLOBALS['reader_delivery_decrypt_calls'] = 0;
    $GLOBALS['reader_delivery_capability_issue_calls'] = 0;
    $GLOBALS['reader_delivery_decrypted_content'] = null;
    $GLOBALS['reader_delivery_buffer_max'] = null;
    $GLOBALS['reader_delivery_upload_basedir'] = sys_get_temp_dir();
    $GLOBALS['reader_delivery_last_status'] = 0;
    $GLOBALS['reader_delivery_current_user'] = 0;
    $GLOBALS['reader_delivery_principal_reads'] = 0;
    $GLOBALS['reader_delivery_expect_policy_principal'] = false;
    $GLOBALS['wpdb'] = new Reader_Delivery_WPDB();
    unset( $_SERVER['HTTP_RANGE'] );
}

function reader_delivery_error_is( $response, $code, $status ) {
    return $response instanceof WP_Error
        && $code === $response->get_error_code()
        && (int) $status === (int) ( $response->get_error_data()['status'] ?? 0 );
}

function reader_delivery_run_stream_child( $fixture_path, $range = '', $mode = 'local', $fault = '', $expected_stderr = '' ) {
    $descriptors = array(
        1 => array( 'pipe', 'w' ),
        2 => array( 'pipe', 'w' ),
    );
    $switch = 'linked' === $mode ? '--stream-linked' : ( 'drive-encrypted' === $mode
        ? '--stream-drive-encrypted'
        : ( 'drive' === $mode ? '--stream-drive' : ( 'inline' === $mode ? '--stream-inline-local' : '--stream-local' ) ) );
    $process = proc_open(
        array( PHP_BINARY, __FILE__, $switch, (string) $fixture_path, (string) $range, (string) $fault ),
        $descriptors,
        $pipes,
        null,
        null,
        array( 'bypass_shell' => true )
    );
    reader_delivery_assert( is_resource( $process ), 'reader-stream-child-starts', false );

    stream_set_blocking( $pipes[1], false );
    stream_set_blocking( $pipes[2], false );
    $stdout = '';
    $stderr = '';
    $deadline = microtime( true ) + READER_DELIVERY_STREAM_TIMEOUT_SECONDS;
    $status = proc_get_status( $process );
    $timed_out = false;
    $signaled = is_array( $status ) && ! empty( $status['signaled'] );

    while ( is_array( $status ) && ! empty( $status['running'] ) ) {
        $read = array( $pipes[1], $pipes[2] );
        $write = null;
        $except = null;
        $selected = stream_select( $read, $write, $except, 0, 100000 );
        reader_delivery_assert( false !== $selected, 'reader-stream-child-stream-select', false );

        foreach ( $read as $stream ) {
            $chunk = stream_get_contents( $stream );
            reader_delivery_assert( false !== $chunk, 'reader-stream-child-stream-read', false );
            if ( $stream === $pipes[1] ) {
                $stdout .= $chunk;
            } else {
                $stderr .= $chunk;
            }
        }

        if ( microtime( true ) > $deadline ) {
            $timed_out = true;
            proc_terminate( $process );
            $grace_deadline = microtime( true ) + 1.0;
            do {
                usleep( 10000 );
                $status = proc_get_status( $process );
            } while ( is_array( $status ) && ! empty( $status['running'] ) && microtime( true ) < $grace_deadline );

            if ( is_array( $status ) && ! empty( $status['running'] ) ) {
                proc_terminate( $process, 9 );
                usleep( 10000 );
                $status = proc_get_status( $process );
            }
            break;
        }

        $status = proc_get_status( $process );
        $signaled = $signaled || ! empty( $status['signaled'] );
    }

    $stdout_chunk = stream_get_contents( $pipes[1] );
    $stderr_chunk = stream_get_contents( $pipes[2] );
    reader_delivery_assert( false !== $stdout_chunk && false !== $stderr_chunk, 'reader-stream-child-final-stream-read', false );
    $stdout .= $stdout_chunk;
    $stderr .= $stderr_chunk;
    fclose( $pipes[1] );
    fclose( $pipes[2] );
    $exit_code = proc_close( $process );
    $reported_exit_code = is_array( $status ) ? (int) ( $status['exitcode'] ?? -1 ) : -1;
    if ( -1 === $exit_code && $reported_exit_code >= 0 ) {
        $exit_code = $reported_exit_code;
    }

    reader_delivery_assert( ! $timed_out, 'reader-stream-child-timeout', false );
    reader_delivery_assert( ! $signaled, 'reader-stream-child-signal', false );
    reader_delivery_assert( 0 === $exit_code, 'reader-stream-child-exit', false );
    reader_delivery_assert(
        '' === $expected_stderr ? '' === $stderr : false !== strpos( $stderr, $expected_stderr ),
        'reader-stream-child-stderr',
        false
    );

    return array( $exit_code, $stdout, $stderr );
}

function reader_delivery_inline_content() {
    return "reader-inline\0\xFF\xFE\x80-content";
}

function reader_delivery_assert_stream_result( array $result, $expected_body, $expected_status, $label ) {
    list( $exit_code, $output, $error ) = $result;
    $status_marker = '|status:';
    $status_position = strrpos( $output, $status_marker );
    reader_delivery_assert( false !== $status_position, $label . '-status-marker', false );
    if ( false === $status_position ) {
        return;
    }

    $body = substr( $output, 0, $status_position );
    $status = (int) substr( $output, $status_position + strlen( $status_marker ) );
    reader_delivery_assert( 0 === $exit_code, $label . '-exit' );
    reader_delivery_assert( '' === $error, $label . '-stderr' );
    reader_delivery_assert( (int) $expected_status === $status, $label . '-status' );
    reader_delivery_assert( $expected_body === $body, $label . '-body-is-byte-exact' );
}

function reader_delivery_assert_drive_stream_result( array $result, $expected_body, $expected_status, $label, $expected_range = 'full', $expected_stderr = '' ) {
    list( $exit_code, $output, $error ) = $result;
    $marker_position = strpos( $output, '|drive_reads:' );
    reader_delivery_assert( false !== $marker_position, $label . '-stream-marker', false );
    if ( false === $marker_position ) {
        return;
    }

    $body = substr( $output, 0, $marker_position );
    $status_position = strrpos( $output, '|status:' );
    reader_delivery_assert( false !== $status_position, $label . '-status-marker', false );
    $status = false === $status_position ? 0 : (int) substr( $output, $status_position + strlen( '|status:' ) );
    $stats = substr( $output, $marker_position, false === $status_position ? null : $status_position - $marker_position );
    preg_match( '/\|drive_reads:(\d+)\|drive_max_read:(\d+)\|drive_last_read:(\d+)\|drive_closed:(\d+)\|drive_requested:([^|]+)/', $stats, $matches );
    reader_delivery_assert( 0 === $exit_code, $label . '-exit' );
    reader_delivery_assert( '' === $expected_stderr ? '' === $error : false !== strpos( $error, $expected_stderr ), $label . '-stderr' );
    reader_delivery_assert( (int) $expected_status === $status, $label . '-status' );
    reader_delivery_assert( $expected_body === $body, $label . '-body-is-byte-exact' );
    reader_delivery_assert( isset( $matches[1] ) && (int) $matches[1] > 0, $label . '-stream-read' );
    reader_delivery_assert( isset( $matches[2] ) && (int) $matches[2] <= 1024 * 1024, $label . '-reads-at-most-one-megabyte' );
    reader_delivery_assert( isset( $matches[4] ) && '1' === $matches[4], $label . '-stream-closed' );
    reader_delivery_assert( isset( $matches[5] ) && $expected_range === $matches[5], $label . '-requested-provider-range' );
}

require_once __DIR__ . '/fixtures/reader/lms-session-gateway.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-media-capability.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-projection-classifier.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-membership-adapter.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-adapter.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-version-toc-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-pdf-outline-extractor.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-version-navigation-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-reader-controller.php';
require_once __DIR__ . '/fixtures/linked-file-fixture.php';

/**
 * A linked version on real files, with the controller reading through the fixture.
 *
 * @param string $state File state to set up.
 * @return array{0:Free_Library_REST_Reader_Controller,1:Linked_Fixture}
 */
function reader_delivery_linked( $state = 'ok' ) {
	$fixture = new Linked_Fixture();
	if ( 'changed' === $state ) {
		$fixture->write( 'other bytes', 1700000900 );
	} elseif ( 'missing' === $state ) {
		unlink( $fixture->path() );
	} elseif ( 'unavailable' === $state ) {
		$fixture->configuration['folder'] = 'elsewhere';
	}
	reader_delivery_reset( null, reader_delivery_version( array( 'source_type' => 'source_object', 'source_value' => LINKED_UUID ) ) );
	$controller = new Free_Library_REST_Reader_Controller();
	( new ReflectionProperty( $controller, 'linked_files' ) )->setValue( $controller, $fixture->service() );
	return array( $controller, $fixture );
}

if ( '--stream-linked' === ( $argv[1] ?? '' ) ) {
	list( $controller ) = reader_delivery_linked();
	if ( '' !== ( $argv[3] ?? '' ) ) {
		$_SERVER['HTTP_RANGE'] = $argv[3];
	}
	if ( 'HEAD' === ( $argv[4] ?? '' ) ) {
		$_SERVER['REQUEST_METHOD'] = 'HEAD';
	}
	register_shutdown_function(
		static function () {
			echo '|status:' . (int) $GLOBALS['reader_delivery_last_status'];
		}
	);
	$controller->stream_reader_asset( new Reader_Delivery_Request( array( 'id' => 111 ), array( 'media_cap' => Free_Library_Media_Capability::issue( reader_delivery_item(), 'reader', 'version', 111 ) ) ) );
	exit( 1 );
}

if ( in_array( ( $argv[1] ?? '' ), array( '--stream-local', '--stream-inline-local', '--stream-drive', '--stream-drive-encrypted' ), true ) ) {
    $inline = '--stream-inline-local' === $argv[1];
    $drive_encrypted = '--stream-drive-encrypted' === $argv[1];
    $drive = '--stream-drive' === $argv[1] || $drive_encrypted;
    $encrypted = $inline || $drive_encrypted;
    $fixture_path = (string) ( $argv[2] ?? '' );
    $range = (string) ( $argv[3] ?? '' );
    $drive_fault = (string) ( $argv[4] ?? '' );

	$blocked_buffer = in_array( $drive_fault, array( 'retained-buffer', 'nested-retained-buffer' ), true );
	if ( $blocked_buffer ) {
		ob_start( null, 0, PHP_OUTPUT_HANDLER_CLEANABLE | PHP_OUTPUT_HANDLER_FLUSHABLE );
		echo 'Synthetic host prefix';
		if ( 'nested-retained-buffer' === $drive_fault ) {
			ob_start();
			echo 'Synthetic removable prefix';
		}
		$drive_fault = '';
	} elseif ( 'removable-buffers' === $drive_fault ) {
		ob_start();
		echo 'Synthetic outer prefix';
		ob_start();
		echo 'Synthetic inner prefix';
		$drive_fault = '';
	}
    if ( 'head' === $drive_fault ) {
        $_SERVER['REQUEST_METHOD'] = 'HEAD';
        $drive_fault               = '';
    }
    $decrypt_failure = 'decrypt_failure' === $drive_fault;
    if ( $decrypt_failure ) {
        $drive_fault = '';
    }
    $drive_size_state = in_array( $drive_fault, array( 'cached_size', 'details_unavailable' ), true ) ? $drive_fault : '';
    if ( '' !== $drive_size_state ) {
        $drive_fault = '';
    }
    $item = reader_delivery_item();
    $version = reader_delivery_version( array(
        'source_value' => basename( $fixture_path ),
        'source_type' => $drive ? 'google_drive' : 'local_file',
        'is_encrypted' => $encrypted ? 1 : 0,
    ) + ( str_ends_with( $fixture_path, '.mp3' ) ? array( 'file_type' => 'mp3', 'original_filename' => 'recording.mp3' ) : array() ) );
    reader_delivery_reset( $item, $version );
    $GLOBALS['reader_delivery_upload_basedir'] = dirname( $fixture_path );
    $GLOBALS['reader_delivery_drive_fixture'] = $fixture_path;
    $GLOBALS['reader_delivery_drive_fault'] = $drive_fault;
    $GLOBALS['reader_delivery_drive_authorized'] = $drive;
    if ( $drive && ! $drive_encrypted ) {
        // A tiny synthetic cap proves unencrypted provider delivery does not
        // enter the buffered/encrypted reader path.
        $GLOBALS['reader_delivery_buffer_max'] = 1;
    }
    if ( $encrypted ) {
        $GLOBALS['reader_delivery_decrypted_content'] = reader_delivery_inline_content();
    }
    if ( $decrypt_failure ) {
        $GLOBALS['reader_delivery_decrypted_content'] = new WP_Error( 'decryption_error', 'Synthetic authentication failure.' );
    }
    if ( '' !== $drive_size_state ) {
        // Drive metadata is unavailable; only a remembered size (stored as the
        // options table returns it, a decimal string) can answer the range.
        $GLOBALS['reader_delivery_drive_details_fail'] = true;
        if ( 'cached_size' === $drive_size_state ) {
            $GLOBALS['reader_delivery_transients'][ 'free_library_drive_size_' . substr( hash( 'sha256', basename( $fixture_path ) ), 0, 32 ) ] = (string) filesize( $fixture_path );
        }
    }
    if ( '' !== $range ) {
        $_SERVER['HTTP_RANGE'] = $range;
    }
	register_shutdown_function(
		static function () use ( $drive, $encrypted, $blocked_buffer, $fixture_path ) {
			if ( $blocked_buffer ) {
				foreach ( get_resources( 'stream' ) as $resource ) {
					$metadata = stream_get_meta_data( $resource );
					reader_delivery_assert( ( $metadata['uri'] ?? '' ) !== $fixture_path, 'blocked-buffer-releases-local-fixture-handle', false );
				}
				if ( $drive ) {
					$stream = $GLOBALS['reader_delivery_drive_stream'];
					reader_delivery_assert( is_object( $stream ) && $stream->closed, 'blocked-buffer-closes-provider-stream', false );
					if ( ! $encrypted ) {
						reader_delivery_assert( array() === $stream->read_sizes, 'blocked-buffer-never-reads-unencrypted-provider-body', false );
					}
				}
			} elseif ( $drive ) {
				$stream    = $GLOBALS['reader_delivery_drive_stream'];
				$sizes     = is_object( $stream ) && isset( $stream->read_sizes ) ? $stream->read_sizes : array();
				$max_read  = empty( $sizes ) ? 0 : max( $sizes );
				$last_read = empty( $sizes ) ? 0 : end( $sizes );
				$closed    = is_object( $stream ) && ! empty( $stream->closed ) ? 1 : 0;
				$requested = $GLOBALS['reader_delivery_drive_requested_range'];
				echo '|drive_reads:' . count( $sizes )
					. '|drive_max_read:' . (int) $max_read
					. '|drive_last_read:' . (int) $last_read
					. '|drive_closed:' . (int) $closed
					. '|drive_requested:' . ( null === $requested[0] ? 'full' : ( (int) $requested[0] . '-' . (int) $requested[1] ) )
					. '|drive_opens:' . (int) $GLOBALS['reader_delivery_drive_open_calls']
					. '|drive_downloads:' . (int) $GLOBALS['reader_delivery_drive_download_calls']
					. '|decrypt_calls:' . (int) $GLOBALS['reader_delivery_decrypt_calls'];
			}
			echo '|status:' . (int) $GLOBALS['reader_delivery_last_status'];
		}
	);
    $request_params = $encrypted || $drive
        ? array( 'media_cap' => Free_Library_Media_Capability::issue( $item, 'reader', 'version', 111 ) )
        : array();
    $response = ( new Free_Library_REST_Reader_Controller() )->stream_reader_asset( new Reader_Delivery_Request( array( 'id' => 111 ), $request_params ) );
    if ( is_wp_error( $response ) ) {
        echo '|error:' . $response->get_error_code();
        exit( 0 );
    }
    exit( 3 );
}

$GLOBALS['reader_delivery_assertions'] = 0;
reader_delivery_reset();
$controller = new Free_Library_REST_Reader_Controller();
$controller->register_routes();
reader_delivery_assert( 2 === count( $GLOBALS['reader_delivery_registered_routes'] ), 'reader-registers-two-routes' );
$registered_routes = array_map( static function( $route ) {
    $definition = $route['definitions'][0] ?? array();

    return array( $route['route'], $definition['methods'] ?? '', $definition['callback'][1] ?? '', $definition['permission_callback'] ?? '' );
}, $GLOBALS['reader_delivery_registered_routes'] );
reader_delivery_assert(
    array(
        array( '/reader/versions/(?P<id>[\\d]+)', WP_REST_Server::READABLE, 'get_reader_version', '__return_true' ),
        array( '/reader/assets/(?P<id>[\\d]+)', WP_REST_Server::READABLE, 'stream_reader_asset', '__return_true' ),
    ) === $registered_routes,
    'reader-routes-retain-handler-and-route-level-permission-contracts'
);

reader_delivery_reset();
$response = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 0 ) ) );
reader_delivery_assert( reader_delivery_error_is( $response, 'bad_request', 400 ), 'reader-version-invalid-id-is-400' );
reader_delivery_assert( empty( $GLOBALS['wpdb']->queries ) && 0 === $GLOBALS['reader_delivery_access_checks'] && 0 === $GLOBALS['reader_delivery_item_read_calls'], 'reader-version-invalid-id-has-no-db-or-access-fallback' );

reader_delivery_reset();
$GLOBALS['reader_delivery_versions'] = array();
$response = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 999 ) ) );
reader_delivery_assert( reader_delivery_error_is( $response, 'reader_version_not_found', 404 ), 'reader-version-missing-is-non-enumerable' );
reader_delivery_assert( 1 === count( $GLOBALS['wpdb']->queries ) && 0 === $GLOBALS['reader_delivery_access_checks'] && 0 === $GLOBALS['reader_delivery_item_read_calls'], 'reader-version-missing-stops-before-item-access-or-reader-data' );

$reader_version_prepare = $GLOBALS['wpdb']->prepared[0] ?? array();
reader_delivery_assert( 'SELECT * FROM wp_free_library_item_versions WHERE id = %d' === ( $reader_version_prepare['query'] ?? '' ) && array( 999 ) === ( $reader_version_prepare['args'] ?? array() ), 'reader-version-missing-retains-prepared-version-id-boundary' );

reader_delivery_reset();
$GLOBALS['wpdb']->version_row_failure = 'null';
$response = $controller->stream_reader_asset( new Reader_Delivery_Request( array( 'id' => 111 ), array( 'media_cap' => 'valid-capability' ) ) );
reader_delivery_assert( reader_delivery_error_is( $response, 'db_error', 500 ), 'reader-version-db-failure-is-generic-500' );
reader_delivery_assert( false === strpos( serialize( $response ), 'private reader version SQL detail' ), 'reader-version-db-failure-does-not-leak-sql-detail' );
reader_delivery_assert( 1 === count( $GLOBALS['wpdb']->queries ) && 0 === $GLOBALS['reader_delivery_access_checks'] && 0 === $GLOBALS['reader_delivery_item_read_calls'] && 0 === $GLOBALS['reader_delivery_drive_instance_calls'] && 0 === $GLOBALS['reader_delivery_protected_path_checks'] && 0 === $GLOBALS['reader_delivery_capability_issue_calls'], 'reader-version-db-failure-stops-before-authority-capability-provider-or-storage' );

reader_delivery_reset();
$GLOBALS['wpdb']->version_row_failure = 'partial';
$response = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
reader_delivery_assert( reader_delivery_error_is( $response, 'db_error', 500 ), 'reader-partial-version-db-failure-is-generic-500' );
reader_delivery_assert( 1 === count( $GLOBALS['wpdb']->queries ) && 0 === $GLOBALS['reader_delivery_access_checks'] && 0 === $GLOBALS['reader_delivery_item_read_calls'] && 0 === $GLOBALS['reader_delivery_capability_issue_calls'], 'reader-partial-version-db-failure-stops-before-access-reader-data-or-capability' );

reader_delivery_reset( null, reader_delivery_version( array( 'readiness_status' => 'processing' ) ) );
$response = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
reader_delivery_assert( reader_delivery_error_is( $response, 'reader_version_not_found', 404 ), 'reader-version-non-ready-is-non-enumerable' );
reader_delivery_assert( 1 === count( $GLOBALS['wpdb']->queries ) && 0 === $GLOBALS['reader_delivery_access_checks'], 'reader-version-non-ready-stops-before-parent-or-policy' );

// A previously issued capability must not deliver a newly trashed file.
reader_delivery_reset( null, reader_delivery_version( array( 'readiness_status' => 'trashed' ) ) );
$response = $controller->stream_reader_asset( new Reader_Delivery_Request( array( 'id' => 111 ), array( 'media_cap' => 'valid-capability' ) ) );
reader_delivery_assert( reader_delivery_error_is( $response, 'reader_version_not_found', 404 ), 'trashed-reader-asset-refused-even-with-capability' );
reader_delivery_assert( 0 === $GLOBALS['reader_delivery_drive_instance_calls'] && 0 === $GLOBALS['reader_delivery_protected_path_checks'], 'trashed-reader-asset-refused-before-provider-access' );

reader_delivery_reset();
$orphan = reader_delivery_version( array( 'item_id' => 77 ) );
$GLOBALS['reader_delivery_versions'] = array( 111 => $orphan );
$GLOBALS['reader_delivery_items'] = array();
$response = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
reader_delivery_assert( reader_delivery_error_is( $response, 'reader_item_not_found', 404 ), 'reader-parent-missing-is-non-enumerable' );
reader_delivery_assert( 2 === count( $GLOBALS['wpdb']->queries ) && 0 === $GLOBALS['reader_delivery_access_checks'] && 0 === $GLOBALS['reader_delivery_item_read_calls'], 'reader-parent-missing-stops-before-policy-or-reader-data' );

$reader_item_prepare = $GLOBALS['wpdb']->prepared[1] ?? array();
reader_delivery_assert( 'SELECT * FROM wp_free_library_items WHERE id = %d' === ( $reader_item_prepare['query'] ?? '' ) && array( 77 ) === ( $reader_item_prepare['args'] ?? array() ), 'reader-parent-missing-retains-prepared-item-id-boundary' );

reader_delivery_reset();
$GLOBALS['wpdb']->item_row_failure = 'null';
$response = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
reader_delivery_assert( reader_delivery_error_is( $response, 'db_error', 500 ), 'reader-item-db-failure-is-generic-500' );
reader_delivery_assert( false === strpos( serialize( $response ), 'private reader item SQL detail' ), 'reader-item-db-failure-does-not-leak-sql-detail' );
reader_delivery_assert( 2 === count( $GLOBALS['wpdb']->queries ) && 0 === $GLOBALS['reader_delivery_access_checks'] && 0 === $GLOBALS['reader_delivery_item_read_calls'] && 0 === $GLOBALS['reader_delivery_capability_issue_calls'], 'reader-item-db-failure-stops-before-authority-reader-data-or-capability' );

reader_delivery_reset();
$GLOBALS['wpdb']->item_row_failure = 'partial';
$response = $controller->stream_reader_asset( new Reader_Delivery_Request( array( 'id' => 111 ), array( 'media_cap' => 'valid-capability' ) ) );
reader_delivery_assert( reader_delivery_error_is( $response, 'db_error', 500 ), 'reader-partial-item-db-failure-is-generic-500' );
reader_delivery_assert( 2 === count( $GLOBALS['wpdb']->queries ) && 0 === $GLOBALS['reader_delivery_access_checks'] && 0 === $GLOBALS['reader_delivery_item_read_calls'] && 0 === $GLOBALS['reader_delivery_drive_instance_calls'] && 0 === $GLOBALS['reader_delivery_protected_path_checks'], 'reader-partial-item-db-failure-stops-before-authority-provider-or-storage' );

reader_delivery_reset( reader_delivery_item( array( 'visibility' => 'private' ) ) );
$GLOBALS['reader_delivery_access_override'] = false;
$response = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
reader_delivery_assert( reader_delivery_error_is( $response, 'rest_forbidden', 403 ), 'reader-published-inaccessible-remains-forbidden' );
reader_delivery_assert( 0 === $GLOBALS['reader_delivery_edit_checks'] && array( 'canonical' ) === $GLOBALS['reader_delivery_access_operations'] && 1 === $GLOBALS['reader_delivery_principal_reads'] && 0 === $GLOBALS['reader_delivery_item_read_calls'], 'reader-published-inaccessible-enters-the-canonical-download-evaluator-once' );

reader_delivery_reset( reader_delivery_item( array( 'status' => 'draft', 'visibility' => 'public' ) ) );
$response = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
reader_delivery_assert( reader_delivery_error_is( $response, 'reader_item_not_found', 404 ), 'reader-unpublished-inaccessible-is-non-enumerable' );
reader_delivery_assert( 0 === $GLOBALS['reader_delivery_edit_checks'] && array() === $GLOBALS['reader_delivery_edit_principals'] && 0 === $GLOBALS['reader_delivery_access_checks'] && 0 === $GLOBALS['reader_delivery_principal_reads'] && 0 === $GLOBALS['reader_delivery_item_read_calls'], 'reader-unpublished-inaccessible-has-no-canonical-policy-fallback' );

$public_item = reader_delivery_item();
reader_delivery_reset( $public_item );
$response = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
reader_delivery_assert( $response instanceof WP_REST_Response && 200 === $response->status && 'pdf' === $response->data['format'], 'reader-public-ready-version-returns-reader-metadata' );
reader_delivery_assert( 'public' === $response->data['item']['visibility'] && false === $response->data['item']['can_share'] && false === $response->data['item']['can_edit'], 'reader-presents-existing-sharing-authority-without-granting-it' );
reader_delivery_assert( ! array_key_exists( 'sharing_token', $response->data['item'] ), 'reader-item-projection-never-discloses-bearer-token' );
reader_delivery_assert( array( 'canonical' ) === $GLOBALS['reader_delivery_access_operations'] && 1 === $GLOBALS['reader_delivery_principal_reads'] && array( '' ) === $GLOBALS['reader_delivery_item_read_tokens'], 'reader-public-ready-version-uses-the-canonical-evaluator-and-anonymous-read-service-token' );
$reader_headers = $response->get_headers();
reader_delivery_assert( 'private, no-store, max-age=0' === ( $reader_headers['Cache-Control'] ?? '' ), 'reader-metadata-response-is-private-and-no-store' );
reader_delivery_assert( 'no-cache' === ( $reader_headers['Pragma'] ?? '' ), 'reader-metadata-response-is-no-cache' );
parse_str( (string) parse_url( $response->data['asset_url'], PHP_URL_QUERY ), $asset_query );
reader_delivery_assert( '/wp-json/free-library/v1/reader/assets/111' === parse_url( $response->data['asset_url'], PHP_URL_PATH ), 'reader-asset-url-retains-exact-version-route-path' );
reader_delivery_assert( isset( $asset_query['media_cap'] ) && '' !== $asset_query['media_cap'] && ! isset( $asset_query['share_token'] ), 'reader-asset-url-uses-capability-not-share-token-parameter' );
reader_delivery_assert( false === strpos( $response->data['asset_url'], $public_item->sharing_token ), 'reader-asset-url-never-propagates-the-legacy-token' );
reader_delivery_assert( Free_Library_Media_Capability::verify( $asset_query['media_cap'], $public_item, 'reader', 'version', 111 ), 'reader-asset-capability-is-exactly-scoped-to-the-reader-version' );
reader_delivery_assert( 'pdf' === $response->data['version']['format'], 'reader-selected-version-includes-normalized-format' );
reader_delivery_assert( array( 111 ) === array_column( $response->data['available_versions'], 'id' ), 'reader-default-choice-list-includes-the-selected-version' );
reader_delivery_assert( false === strpos( serialize( $response->data['available_versions'] ), 'source_value' ), 'reader-choice-list-never-discloses-source-values' );

$metadata_previous_revision_item = reader_delivery_item( array( 'visibility' => 'private', 'content_revision' => 7 ) );
reader_delivery_reset( $metadata_previous_revision_item );
$first_metadata_response = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ), array( 'share_token' => $metadata_previous_revision_item->sharing_token ) ) );
reader_delivery_assert( $first_metadata_response instanceof WP_REST_Response, 'reader-fresh-metadata-first-revision-returns-success' );
parse_str( (string) parse_url( $first_metadata_response->data['asset_url'], PHP_URL_QUERY ), $first_metadata_query );
$first_metadata_capability = (string) ( $first_metadata_query['media_cap'] ?? '' );
reader_delivery_assert( '' !== $first_metadata_capability, 'reader-fresh-metadata-first-revision-issues-capability' );

$metadata_current_revision_item = reader_delivery_item( array( 'visibility' => 'private', 'content_revision' => 8 ) );
reader_delivery_reset( $metadata_current_revision_item );
$second_metadata_response = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ), array( 'share_token' => $metadata_current_revision_item->sharing_token ) ) );
reader_delivery_assert( $second_metadata_response instanceof WP_REST_Response, 'reader-fresh-metadata-current-revision-returns-success' );
parse_str( (string) parse_url( $second_metadata_response->data['asset_url'], PHP_URL_QUERY ), $second_metadata_query );
$second_metadata_capability = (string) ( $second_metadata_query['media_cap'] ?? '' );
reader_delivery_assert( '' !== $second_metadata_capability && $second_metadata_capability !== $first_metadata_capability, 'reader-fresh-metadata-reissues-current-revision-capability' );
reader_delivery_assert( Free_Library_Media_Capability::verify( $second_metadata_capability, $metadata_current_revision_item, 'reader', 'version', 111 ), 'reader-fresh-metadata-current-capability-verifies-for-revised-item' );
reader_delivery_assert( ! Free_Library_Media_Capability::verify( $first_metadata_capability, $metadata_current_revision_item, 'reader', 'version', 111 ), 'reader-fresh-metadata-earlier-capability-no-longer-verifies-for-revised-item' );
reader_delivery_assert( false === strpos( serialize( $second_metadata_response ), $metadata_current_revision_item->sharing_token ), 'reader-fresh-metadata-response-does-not-leak-share-token' );

reader_delivery_reset();
$GLOBALS['reader_delivery_item_read_result']['versions'] = array(
    (array) reader_delivery_version( array( 'id' => 115, 'is_primary' => 0, 'original_filename' => 'later.pdf' ) ),
    (array) reader_delivery_version( array( 'id' => 112, 'is_primary' => 0, 'file_type' => 'application/epub+zip', 'original_filename' => 'reader-fixture.epub' ) ),
    (array) reader_delivery_version( array( 'id' => 111, 'is_primary' => 1 ) ),
    (array) reader_delivery_version( array( 'id' => 114, 'is_primary' => 0, 'language_code' => '', 'file_type' => 'epub', 'original_filename' => 'language-fallback.epub' ) ),
    (array) reader_delivery_version( array( 'id' => 116, 'language_code' => 'pl', 'file_type' => 'epub', 'original_filename' => 'polish.epub' ) ),
    (array) reader_delivery_version( array( 'id' => 124, 'is_primary' => 0, 'superseded_by' => 111, 'file_type' => 'epub', 'original_filename' => 'replaced.epub' ) ),
    (array) reader_delivery_version( array( 'id' => 126, 'is_primary' => 0, 'superseded_by' => 127, 'file_type' => 'epub', 'original_filename' => 'orphaned-successor.epub' ) ),
    (array) reader_delivery_version( array( 'id' => 127, 'is_primary' => 0, 'readiness_status' => 'trashed', 'file_type' => 'epub', 'original_filename' => 'withdrawn-successor.epub' ) ),
    (array) reader_delivery_version( array( 'id' => 117, 'version_role' => 'translated_document', 'file_type' => 'epub', 'original_filename' => 'translated.epub' ) ),
    (array) reader_delivery_version( array( 'id' => 118, 'source_type' => 'url', 'file_type' => 'epub', 'original_filename' => 'remote.epub' ) ),
    (array) reader_delivery_version( array( 'id' => 119, 'file_type' => 'application/octet-stream', 'original_filename' => 'unsupported.bin' ) ),
    (array) reader_delivery_version( array( 'id' => 120, 'readiness_status' => 'processing', 'file_type' => 'epub', 'original_filename' => 'processing.epub' ) ),
    (array) reader_delivery_version( array( 'id' => 121, 'item_id' => 99, 'file_type' => 'epub', 'original_filename' => 'foreign-item.epub' ) ),
    array_diff_key(
        (array) reader_delivery_version( array( 'id' => 122, 'file_type' => 'epub', 'original_filename' => 'missing-readiness.epub' ) ),
        array( 'readiness_status' => true )
    ),
);
$response = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
reader_delivery_assert( $response instanceof WP_REST_Response, 'reader-multiple-compatible-files-return-metadata' );
reader_delivery_assert( array( 111, 112, 114, 115, 126 ) === array_column( $response->data['available_versions'], 'id' ), 'reader-choices-are-primary-first-then-id-with-item-language-fallback-and-exclude-other-authorities' );
reader_delivery_assert( array( 'pdf', 'epub', 'epub', 'pdf', 'epub' ) === array_column( $response->data['available_versions'], 'format' ), 'reader-choices-publish-only-normalized-supported-formats' );
reader_delivery_assert( false === strpos( serialize( $response->data['available_versions'] ), 'source_value' ), 'reader-multiple-choice-list-remains-locator-free' );

// A selected version that was itself replaced stays available to an exact link.
reader_delivery_reset( reader_delivery_item(), reader_delivery_version( array( 'id' => 111, 'superseded_by' => 125 ) ) );
$GLOBALS['reader_delivery_item_read_result']['versions'] = array(
	(array) reader_delivery_version( array( 'id' => 125, 'is_primary' => 0, 'file_type' => 'epub', 'original_filename' => 'successor.epub' ) ),
	(array) reader_delivery_version( array( 'id' => 111, 'superseded_by' => 125 ) ),
);
$response = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
reader_delivery_assert( $response instanceof WP_REST_Response && array( 111, 125 ) === array_column( $response->data['available_versions'], 'id' ), 'reader-selected-superseded-version-stays-for-exact-links' );

$translated_document_item    = reader_delivery_item();
$translated_document_version = reader_delivery_version(
	array(
		'id'                => 117,
		'file_type'         => 'application/epub+zip',
		'original_filename' => 'translated.epub',
		'version_role'      => 'translated_document',
	)
);
$role_alias_candidate        = reader_delivery_version(
	array(
		'id'                => 123,
		'is_primary'        => 0,
		'file_type'         => 'application/epub+zip',
		'original_filename' => 'legacy-role.epub',
		'version_role'      => 'translation',
	)
);
reader_delivery_reset( $translated_document_item, $translated_document_version );
$GLOBALS['reader_delivery_item_read_result']['versions'] = array(
	(array) $translated_document_version,
	(array) $role_alias_candidate,
);
$response = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 117 ) ) );
reader_delivery_assert(
	$response instanceof WP_REST_Response
		&& array( 117 ) === array_column( $response->data['available_versions'], 'id' )
		&& 'translated_document' === ( $response->data['available_versions'][0]['version_role'] ?? null ),
	'reader translated-document selection excludes a candidate carrying the retired translation role'
);

$private_item = reader_delivery_item( array( 'visibility' => 'private' ) );
reader_delivery_reset( $private_item );
$response = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ), array( 'share_token' => $private_item->sharing_token ) ) );
reader_delivery_assert( $response instanceof WP_REST_Response, 'reader-private-ready-version-retains-legacy-token-access' );
reader_delivery_assert( array( $private_item->sharing_token ) === $GLOBALS['reader_delivery_access_tokens'] && 1 === $GLOBALS['reader_delivery_principal_reads'] && array( $private_item->sharing_token ) === $GLOBALS['reader_delivery_item_read_tokens'], 'reader-private-legacy-token-remains-bound-to-canonical-access-and-item-read-service' );
reader_delivery_assert( false === strpos( $response->data['asset_url'], $private_item->sharing_token ), 'reader-private-asset-url-still-does-not-leak-legacy-token' );
reader_delivery_assert( false === strpos( serialize( $response ), $private_item->sharing_token ), 'reader-private-response-does-not-leak-legacy-token' );

reader_delivery_reset(
	reader_delivery_item(
		array(
			'status'     => 'draft',
			'visibility' => 'private',
		)
	)
);
$GLOBALS['reader_delivery_editor']       = true;
$GLOBALS['reader_delivery_current_user'] = 17;
$response                                = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
reader_delivery_assert( $response instanceof WP_REST_Response, 'reader-unpublished-editor-retains-access' );
reader_delivery_assert( 1 === $GLOBALS['reader_delivery_edit_checks'] && array( 'canonical' ) === $GLOBALS['reader_delivery_access_operations'] && 1 === $GLOBALS['reader_delivery_principal_reads'], 'reader-unpublished-editor-still-consults-the-canonical-evaluator' );
parse_str( (string) ( explode( '?', $response->data['asset_url'], 2 )[1] ?? '' ), $private_draft_query );
reader_delivery_assert( Free_Library_Media_Capability::verify( $private_draft_query['media_cap'] ?? '', $GLOBALS['reader_delivery_items'][41], 'reader', 'version', 111 ), 'reader-real-named-editor-retains-current-private-draft-credential' );

$public_draft = reader_delivery_item(
	array(
		'status'       => 'draft',
		'visibility'   => 'public',
		'access_level' => 'public',
		'author_id'    => 99,
	)
);
reader_delivery_reset( $public_draft );
$GLOBALS['reader_delivery_current_user'] = 17;
$GLOBALS['reader_delivery_editor']       = true;
$response                                = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
reader_delivery_assert( $response instanceof WP_REST_Response, 'reader-editor-obtains-public-draft-credential' );
parse_str( (string) ( explode( '?', $response->data['asset_url'], 2 )[1] ?? '' ), $draft_query );
$draft_capability = $draft_query['media_cap'] ?? '';
reader_delivery_assert( '' !== $draft_capability && Free_Library_Media_Capability::verify( $draft_capability, $public_draft, 'reader', 'version', 111 ), 'reader-current-editor-credential-reproves-draft-admission' );
$GLOBALS['reader_delivery_current_user'] = 0;
reader_delivery_assert( Free_Library_Media_Capability::verify( $draft_capability, $public_draft, 'reader', 'version', 111 ) && 0 === get_current_user_id() && 17 === end( $GLOBALS['reader_delivery_edit_principals'] ), 'reader-cookieless-draft-reproves-signed-editor-without-rebinding' );
foreach ( array( 17, 0 ) as $draft_request_user ) {
	reader_delivery_reset( $public_draft );
	$GLOBALS['reader_delivery_current_user'] = $draft_request_user;
	reader_delivery_assert( true === Free_Library_Policy_Service::decide_item_content_read( $public_draft, '', 17 )['allowed'], 'reader-public-draft-content-policy-alone-still-allows-after-editor-role-loss' );
	reader_delivery_assert( ! Free_Library_Media_Capability::verify( $draft_capability, $public_draft, 'reader', 'version', 111 ), 'reader-editor-role-loss-revokes-unchanged-public-draft-credential' );
	$response = $controller->stream_reader_asset( new Reader_Delivery_Request( array( 'id' => 111 ), array( 'media_cap' => $draft_capability ) ) );
	reader_delivery_assert( reader_delivery_error_is( $response, 'reader_item_not_found', 404 ), 'reader-revoked-draft-credential-retains-ordinary-nonenumerable-refusal' );
	reader_delivery_assert( 0 === $GLOBALS['reader_delivery_protected_path_checks'] && 0 === $GLOBALS['reader_delivery_drive_instance_calls'] && 0 === $GLOBALS['reader_delivery_item_read_calls'], 'reader-revoked-draft-stops-before-storage-provider-or-projection' );
}
reader_delivery_reset( $public_item, reader_delivery_version( array( 'file_type' => 'application/octet-stream', 'original_filename' => 'reader-fixture.bin' ) ) );
$response = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
reader_delivery_assert( reader_delivery_error_is( $response, 'unsupported_reader_format', 415 ), 'reader-unsupported-format-is-rejected-after-access' );
reader_delivery_assert( 1 === $GLOBALS['reader_delivery_access_checks'] && 1 === $GLOBALS['reader_delivery_principal_reads'] && 0 === $GLOBALS['reader_delivery_item_read_calls'], 'reader-unsupported-format-never-loads-reader-item-data' );

reader_delivery_reset( $private_item );
$GLOBALS['reader_delivery_access_override'] = false;
$valid_capability = Free_Library_Media_Capability::issue( $private_item, 'reader', 'version', 111, 0, null, $private_item->sharing_token );
$response = $controller->stream_reader_asset( new Reader_Delivery_Request( array( 'id' => 111 ), array( 'media_cap' => $valid_capability ) ) );
reader_delivery_assert( reader_delivery_error_is( $response, 'invalid_file_path', 400 ), 'reader-valid-capability-reaches-path-validation-without-streaming' );
reader_delivery_assert( 0 === $GLOBALS['reader_delivery_access_checks'] && 0 === $GLOBALS['reader_delivery_principal_reads'], 'reader-valid-link-capability-reproves-policy-without-ambient-principal-fallback' );

$rotated_private_item                = clone $private_item;
$rotated_private_item->sharing_token = 'replacement-synthetic-reader-link';
reader_delivery_reset( $rotated_private_item );
$response = $controller->stream_reader_asset( new Reader_Delivery_Request( array( 'id' => 111 ), array( 'media_cap' => $valid_capability ) ) );
reader_delivery_assert( reader_delivery_error_is( $response, 'rest_forbidden', 403 ), 'reader-rotated-link-revokes-the-existing-asset-credential' );
reader_delivery_assert( 0 === $GLOBALS['reader_delivery_protected_path_checks'] && 0 === $GLOBALS['reader_delivery_drive_instance_calls'] && 0 === $GLOBALS['reader_delivery_item_read_calls'], 'reader-revocation-stops-before-storage-provider-or-item-projection' );

$owned_reader_item = reader_delivery_item( array(
    'lms_mode'   => 1,
    'extra_data' => array( 'lms_course_id' => 71, 'lms_sync_mode' => 'owned' ),
) );
reader_delivery_reset( $owned_reader_item );
$GLOBALS['reader_delivery_access_override'] = false;
$owned_reader_capability = Free_Library_Media_Capability::issue( $owned_reader_item, 'reader', 'version', 111 );
$response = $controller->stream_reader_asset( new Reader_Delivery_Request( array( 'id' => 111 ), array( 'media_cap' => $owned_reader_capability ) ) );
reader_delivery_assert( reader_delivery_error_is( $response, 'reader_item_not_found', 404 ), 'reader-owned-capability-cannot-bypass-current-lms-authority' );
reader_delivery_assert( 1 === $GLOBALS['reader_delivery_access_checks'] && 0 === $GLOBALS['reader_delivery_principal_reads'], 'reader-owned-capability-revalidates-through-the-LMS-first-canonical-path-before standalone policy reads' );

// Browser metadata requests use apiFetch authentication, while PDF.js/EPUB
// requests go directly to asset_url. Preserve the cookie principal on that hop.
reader_delivery_reset( $owned_reader_item );
$GLOBALS['reader_delivery_current_user'] = 17;
IARF_LMS_Library_Gateway::$allowed_user_id = 17;
$response = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
reader_delivery_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'reader-owned-authorized-member-metadata-loads' );
parse_str( (string) parse_url( $response->data['asset_url'], PHP_URL_QUERY ), $owned_query );
reader_delivery_assert( 'synthetic-reader-nonce-17' === ( $owned_query['_wpnonce'] ?? '' ), 'reader-owned-assets-retain-current-session-rest-nonce' );
reader_delivery_assert( Free_Library_Media_Capability::verify( $owned_query['media_cap'], $owned_reader_item, 'reader', 'version', 111 ), 'reader-owned-session-auth-retains-scoped-capability' );
reader_delivery_assert( 'private, no-store, max-age=0' === $response->get_headers()['Cache-Control'], 'reader-owned-session-url-is-never-publicly-cached' );
reader_delivery_assert( array_key_exists( 'toc', $response->data ) && null === $response->data['toc'], 'reader-clean-absent-navigation-remains-null' );
Free_Library_Database::$toc_probe_failed = true;
try {
	$failed_toc = ( new Free_Library_Version_TOC_Service() )->read_published_entries( 111, reader_delivery_version() );
	reader_delivery_assert( reader_delivery_error_is( $failed_toc, 'toc_schema_unavailable', 503 ), 'reader-fixture-observes-the-real-service-schema-failure' );
	$without_navigation = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
	reader_delivery_assert( $without_navigation instanceof WP_REST_Response && 200 === $without_navigation->status && array_key_exists( 'toc', $without_navigation->data ) && null === $without_navigation->data['toc'], 'reader-failed-optional-navigation-keeps-authorized-session-and-runtime-fallback' );
	reader_delivery_assert( 'private, no-store, max-age=0' === $without_navigation->get_headers()['Cache-Control'], 'reader-failed-optional-navigation-retains-private-session-cache-control' );
} finally {
	Free_Library_Database::$toc_probe_failed = false;
}
$response = $controller->stream_reader_asset( new Reader_Delivery_Request( array( 'id' => 111 ), $owned_query ) );
reader_delivery_assert( reader_delivery_error_is( $response, 'invalid_file_path', 400 ), 'reader-owned-authorized-session-reaches-file-validation' );
// A coarse item grant and a valid capability cannot publish another ready draft.
$unpublished                              = reader_delivery_version(
	array(
		'id'                => 112,
		'original_filename' => 'private-draft-112.pdf',
	)
);
$GLOBALS['reader_delivery_versions'][112] = $unpublished;
$GLOBALS['reader_delivery_item_read_result']['versions'] = array( (array) reader_delivery_version(), (array) $unpublished );
$published_response                                      = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
reader_delivery_assert( $published_response instanceof WP_REST_Response && false === strpos( wp_json_encode( $published_response->data ), 'private-draft-112.pdf' ) && ! in_array( 112, array_column( $published_response->data['available_versions'], 'id' ), true ), 'reader-owned-published-payload-hides-unpublished-ready-variants' );
$draft_metadata = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 112 ) ) );
reader_delivery_assert( reader_delivery_error_is( $draft_metadata, 'navigation_forbidden', 403 ), 'reader-owned-item-allow-does-not-authorize-ready-draft-metadata' );
$draft_cap   = Free_Library_Media_Capability::issue( $owned_reader_item, 'reader', 'version', 112 );
$draft_asset = $controller->stream_reader_asset( new Reader_Delivery_Request( array( 'id' => 112 ), array( 'media_cap' => $draft_cap ) ) );
reader_delivery_assert( reader_delivery_error_is( $draft_asset, 'navigation_forbidden', 403 ), 'reader-owned-valid-cap-does-not-authorize-ready-draft-asset' );
// Model WordPress clearing the principal when the direct asset GET omits nonce.
$GLOBALS['reader_delivery_current_user'] = 0;
$response = $controller->stream_reader_asset( new Reader_Delivery_Request( array( 'id' => 111 ), $owned_query ) );
reader_delivery_assert( reader_delivery_error_is( $response, 'reader_item_not_found', 404 ), 'reader-owned-capability-without-session-still-denied' );
$GLOBALS['reader_delivery_current_user'] = 17;
IARF_LMS_Library_Gateway::$allowed_user_id = 0;
$response = $controller->stream_reader_asset( new Reader_Delivery_Request( array( 'id' => 111 ), $owned_query ) );
reader_delivery_assert( reader_delivery_error_is( $response, 'reader_item_not_found', 404 ), 'reader-owned-revoked-access-denied-with-valid-session-and-capability' );
reader_delivery_reset( $public_item );
$GLOBALS['reader_delivery_current_user'] = 17;
$response = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
parse_str( (string) parse_url( $response->data['asset_url'], PHP_URL_QUERY ), $standalone_query );
reader_delivery_assert( ! isset( $standalone_query['_wpnonce'] ), 'reader-standalone-bearer-delivery-remains-session-independent' );

// A recording is asked for piece by piece while somebody listens, far longer than an address holds.
$lifetime = static function ( string $token ): int {
	$claims = json_decode( base64_decode( strtr( explode( '.', $token )[0], '-_', '+/' ) ), true );
	return $claims['exp'] - $claims['iat'];
};
foreach ( array( 17, 0 ) as $listener ) {
	reader_delivery_reset( $public_item, reader_delivery_version( array( 'original_filename' => 'talk.mp3', 'file_type' => 'mp3' ) ) );
	$GLOBALS['reader_delivery_current_user'] = $listener;
	$response = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
	reader_delivery_assert( $response instanceof WP_REST_Response && 'audio' === $response->data['format'], 'reader-recording-metadata-loads' );
	parse_str( (string) parse_url( $response->data['asset_url'], PHP_URL_QUERY ), $recording_query );
	reader_delivery_assert( ( $listener ? 'synthetic-reader-nonce-17' : null ) === ( $recording_query['_wpnonce'] ?? null ), 'reader-recording-goes-on-with-the-session-of-somebody-signed-in' );
	if ( $listener ) {
		reader_delivery_assert( ! isset( $recording_query['media_cap'] ), 'reader-recording-address-of-somebody-signed-in-is-of-no-use-to-anybody-else' );
	} else {
		reader_delivery_assert( Free_Library_Media_Capability::MAX_TTL === $lifetime( $recording_query['media_cap'] ), 'reader-recording-address-of-a-visitor-holds-as-long-as-one-may' );
	}
}
reader_delivery_assert( Free_Library_Media_Capability::DEFAULT_TTL === $lifetime( $standalone_query['media_cap'] ), 'reader-text-address-keeps-its-short-life' );
// The session alone would not open what only a share link opens.
reader_delivery_reset( $private_item, reader_delivery_version( array( 'original_filename' => 'talk.mp3', 'file_type' => 'mp3' ) ) );
$GLOBALS['reader_delivery_current_user'] = 17;
$response = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ), array( 'share_token' => $private_item->sharing_token ) ) );
parse_str( (string) parse_url( $response->data['asset_url'] ?? '', PHP_URL_QUERY ), $shared_query );
reader_delivery_assert( isset( $shared_query['media_cap'], $shared_query['_wpnonce'] ), 'reader-shared-recording-carries-the-permission-of-its-link' );

reader_delivery_reset( $private_item, reader_delivery_version( array( 'source_type' => 'google_drive', 'source_value' => 'provider-fixture-id' ) ) );
$GLOBALS['reader_delivery_access_override'] = false;
$drive_capability = Free_Library_Media_Capability::issue( $private_item, 'reader', 'version', 111, 0, null, $private_item->sharing_token );
$response = $controller->stream_reader_asset( new Reader_Delivery_Request( array( 'id' => 111 ), array( 'media_cap' => $drive_capability ) ) );
reader_delivery_assert( reader_delivery_error_is( $response, 'gdrive_not_configured', 500 ), 'reader-drive-delivery-retains-its-provider-configuration-failure' );
reader_delivery_assert( 0 === $GLOBALS['reader_delivery_access_checks'] && 0 === $GLOBALS['reader_delivery_principal_reads'] && 1 === $GLOBALS['reader_delivery_drive_instance_calls'] && 1 === $GLOBALS['reader_delivery_drive_authorization_checks'], 'reader-valid-capability-and-provider-branch-have-no-legacy-policy-fallback' );

reader_delivery_reset( $private_item );
$GLOBALS['reader_delivery_access_override'] = false;
$wrong_action_capability = Free_Library_Media_Capability::issue( $private_item, 'download', 'version', 111, 0, null, $private_item->sharing_token );
$response = $controller->stream_reader_asset( new Reader_Delivery_Request( array( 'id' => 111 ), array( 'media_cap' => $wrong_action_capability ) ) );
reader_delivery_assert( reader_delivery_error_is( $response, 'rest_forbidden', 403 ), 'reader-wrong-action-capability-is-rejected' );
reader_delivery_assert( 1 === $GLOBALS['reader_delivery_access_checks'] && 1 === $GLOBALS['reader_delivery_principal_reads'], 'reader-wrong-action-capability-falls-back-once-to-canonical-access' );

reader_delivery_reset( $private_item );
$GLOBALS['reader_delivery_access_override'] = false;
$wrong_resource_capability = Free_Library_Media_Capability::issue( $private_item, 'reader', 'version', 112, 0, null, $private_item->sharing_token );
$response = $controller->stream_reader_asset( new Reader_Delivery_Request( array( 'id' => 111 ), array( 'media_cap' => $wrong_resource_capability ) ) );
reader_delivery_assert( reader_delivery_error_is( $response, 'rest_forbidden', 403 ), 'reader-wrong-resource-capability-is-rejected' );
reader_delivery_assert( 1 === $GLOBALS['reader_delivery_access_checks'] && 1 === $GLOBALS['reader_delivery_principal_reads'], 'reader-wrong-resource-capability-falls-back-once-to-canonical-access' );

$previous_revision_item = reader_delivery_item( array( 'visibility' => 'private', 'content_revision' => 7 ) );
$revision_capability = Free_Library_Media_Capability::issue( $previous_revision_item, 'reader', 'version', 111, 0, null, $previous_revision_item->sharing_token );
$current_revision_item = reader_delivery_item( array( 'visibility' => 'private', 'content_revision' => 8 ) );
reader_delivery_reset( $current_revision_item );
$GLOBALS['reader_delivery_access_override'] = false;
$response = $controller->stream_reader_asset( new Reader_Delivery_Request( array( 'id' => 111 ), array( 'media_cap' => $revision_capability ) ) );
reader_delivery_assert( reader_delivery_error_is( $response, 'rest_forbidden', 403 ), 'reader-earlier-revision-capability-is-rejected' );
reader_delivery_assert( 1 === $GLOBALS['reader_delivery_access_checks'] && 1 === $GLOBALS['reader_delivery_principal_reads'], 'reader-earlier-revision-capability-falls-back-once-to-canonical-access' );

reader_delivery_reset( $private_item );
$response = $controller->stream_reader_asset( new Reader_Delivery_Request( array( 'id' => 111 ), array( 'share_token' => $private_item->sharing_token ) ) );
reader_delivery_assert( reader_delivery_error_is( $response, 'invalid_file_path', 400 ), 'reader-legacy-token-asset-access-still-hits-path-traversal-denial' );
reader_delivery_assert( array( $private_item->sharing_token ) === $GLOBALS['reader_delivery_access_tokens'] && 1 === $GLOBALS['reader_delivery_principal_reads'], 'reader-legacy-token-asset-access-reuses-the-canonical-access-path' );

$stream_content = "reader-fixture\0\xFF\xFE\x80-end";
$stream_fixture = tempnam( sys_get_temp_dir(), 'free-library-reader-' );
reader_delivery_assert( false !== $stream_fixture && false !== file_put_contents( $stream_fixture, $stream_content ), 'reader-stream-fixture-created' );
$inline_fixture = tempnam( sys_get_temp_dir(), 'free-library-reader-inline-' );
reader_delivery_assert( false !== $inline_fixture && false !== file_put_contents( $inline_fixture, 'reader-encrypted-fixture' ), 'reader-inline-stream-fixture-created' );
$drive_content = str_repeat( "0123456789ABCDEF\0", 140000 );
$drive_fixture = tempnam( sys_get_temp_dir(), 'free-library-reader-drive-' );
reader_delivery_assert( false !== $drive_fixture && false !== file_put_contents( $drive_fixture, $drive_content ), 'reader-drive-stream-fixture-created' );
register_shutdown_function( static function() use ( $stream_fixture ) {
    if ( is_file( $stream_fixture ) ) {
        unlink( $stream_fixture );
    }
} );
register_shutdown_function( static function() use ( $inline_fixture ) {
    if ( is_file( $inline_fixture ) ) {
        unlink( $inline_fixture );
    }
} );
register_shutdown_function( static function() use ( $drive_fixture ) {
    if ( is_file( $drive_fixture ) ) {
        unlink( $drive_fixture );
    }
} );

$range_parser = new ReflectionMethod( $controller, 'parse_reader_range' );
reader_delivery_assert( array( 'start' => 14, 'end' => 17, 'status' => 206 ) === $range_parser->invoke( $controller, 'bytes=14-17', strlen( $stream_content ) ), 'reader-range-parser-accepts-closed-range' );
reader_delivery_assert( array( 'start' => 14, 'end' => strlen( $stream_content ) - 1, 'status' => 206 ) === $range_parser->invoke( $controller, 'bytes=14-', strlen( $stream_content ) ), 'reader-range-parser-accepts-open-range' );
reader_delivery_assert( array( 'start' => strlen( $stream_content ) - 4, 'end' => strlen( $stream_content ) - 1, 'status' => 206 ) === $range_parser->invoke( $controller, 'bytes=-4', strlen( $stream_content ) ), 'reader-range-parser-accepts-suffix-range' );
reader_delivery_assert( 416 === $range_parser->invoke( $controller, 'bytes=999-', strlen( $stream_content ) )['status'], 'reader-range-parser-rejects-unsatisfiable-start' );
reader_delivery_assert( 416 === $range_parser->invoke( $controller, 'bytes=8-4', strlen( $stream_content ) )['status'], 'reader-range-parser-rejects-reversed-closed-range' );
reader_delivery_assert( 416 === $range_parser->invoke( $controller, 'bytes=-0', strlen( $stream_content ) )['status'], 'reader-range-parser-rejects-empty-suffix' );
reader_delivery_assert( array( 'start' => 0, 'end' => strlen( $stream_content ) - 1, 'status' => 200 ) === $range_parser->invoke( $controller, 'bytes=0-1,4-6', strlen( $stream_content ) ), 'reader-range-parser-ignores-unsupported-multiple-ranges' );
reader_delivery_assert( 200 === $range_parser->invoke( $controller, 'items=0-1', strlen( $stream_content ) )['status'], 'reader-range-parser-ignores-unsupported-unit' );

// A recording asked for "from here on" is answered in short pieces; every other range in full.
$long = 3000000;
foreach ( array(
	'bytes=0-'        => array( 0, 1048575 ),
	'bytes=1000000-'  => array( 1000000, 2048575 ),
	'bytes=2999990-'  => array( 2999990, 2999999 ),
	'bytes=0-2000000' => array( 0, 2000000 ),
	'bytes=-2000000'  => array( 1000000, 2999999 ),
) as $asked => list( $from, $to ) ) {
	reader_delivery_assert( array( 'start' => $from, 'end' => $to, 'status' => 206 ) === $range_parser->invoke( $controller, $asked, $long, 1048576 ), 'reader-recording-range-' . $asked );
}
reader_delivery_assert( array( 'start' => 0, 'end' => $long - 1, 'status' => 200 ) === $range_parser->invoke( $controller, '', $long, 1048576 ), 'reader-recording-without-a-range-is-whole' );
reader_delivery_assert( $long - 1 === $range_parser->invoke( $controller, 'bytes=0-', $long )['end'], 'reader-text-open-range-runs-to-the-end' );

$recording_fixture = sys_get_temp_dir() . '/reader-delivery-' . bin2hex( random_bytes( 6 ) ) . '.mp3';
$recording_bytes   = random_bytes( 1100000 );
file_put_contents( $recording_fixture, $recording_bytes );
register_shutdown_function( static function () use ( $recording_fixture ) {
	if ( is_file( $recording_fixture ) ) {
		unlink( $recording_fixture );
	}
} );
// Only to browsers that then ask for the rest: WebKit on Linux takes the end of a short answer for the end of the recording.
$safari = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/26.0 Safari/605.1.15';
foreach ( array(
	'chrome'       => array( 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Safari/537.36', true ),
	'firefox'      => array( 'Mozilla/5.0 (X11; Linux x86_64; rv:146.0) Gecko/20100101 Firefox/146.0', true ),
	'safari'       => array( $safari, false ),
	'iphone-other' => array( 'Mozilla/5.0 (iPhone; CPU iPhone OS 26_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/144.0.0.0 Mobile/15E148 Safari/604.1', false ),
	'unknown'      => array( '', false ),
) as $browser => list( $agent, $short ) ) {
	putenv( 'HTTP_USER_AGENT=' . $agent );
	foreach ( array(
		'bytes=0-'        => array( $short ? substr( $recording_bytes, 0, 1048576 ) : $recording_bytes, 206 ),
		'bytes=5-1099999' => array( substr( $recording_bytes, 5 ), 206 ),
		''                => array( $recording_bytes, 200 ),
	) as $asked => list( $expected, $status ) ) {
		reader_delivery_assert_stream_result( reader_delivery_run_stream_child( $recording_fixture, (string) $asked ), $expected, $status, "reader-recording-stream-{$browser}-{$asked}" );
	}
}
putenv( 'HTTP_USER_AGENT' );

$memory_fits = new ReflectionMethod( $controller, 'reader_buffer_memory_fits' );
$memory_limit_bytes = new ReflectionMethod( $controller, 'reader_memory_limit_bytes' );
reader_delivery_assert( 134217728 === $memory_limit_bytes->invoke( $controller, '128M' ), 'reader-memory-limit-parser-handles-megabytes' );
reader_delivery_assert( 1073741824 === $memory_limit_bytes->invoke( $controller, '1G' ), 'reader-memory-limit-parser-handles-gigabytes' );
reader_delivery_assert( null === $memory_limit_bytes->invoke( $controller, '-1' ), 'reader-memory-limit-parser-recognizes-unlimited' );
reader_delivery_assert( true === $memory_fits->invoke( $controller, 1048576, 20971520, 5242880, false ), 'reader-encrypted-memory-estimate-fits-available-budget' );
reader_delivery_assert( false === $memory_fits->invoke( $controller, 1048576, 20971520, 10485760, false ), 'reader-encrypted-memory-estimate-includes-current-usage' );
reader_delivery_assert( true === $memory_fits->invoke( $controller, 1048576, 20971520, 5242880, true ), 'reader-encrypted-memory-estimate-reduces-for-loaded-ciphertext' );

reader_delivery_assert_stream_result(
    reader_delivery_run_stream_child( $stream_fixture ),
    $stream_content,
    200,
    'reader-local-stream-success-exits-in-isolated-child'
);

foreach ( array(
	array( 'local', 'nested-retained-buffer', '' ),
	array( 'inline', 'retained-buffer', '' ),
	array( 'drive', 'retained-buffer', '' ),
	array( 'drive-encrypted', 'retained-buffer', '' ),
	array( 'local', 'retained-buffer', 'bytes=999999-' ),
) as $buffer_case ) {
	reader_delivery_assert_stream_result(
		reader_delivery_run_stream_child( $stream_fixture, $buffer_case[2], $buffer_case[0], $buffer_case[1] ),
		'Synthetic host prefix',
		500,
		'reader-retained-output-buffer-refuses-without-file-bytes-' . $buffer_case[0] . '-' . $buffer_case[2]
	);
}
reader_delivery_assert_stream_result(
	reader_delivery_run_stream_child( $stream_fixture, '', 'local', 'removable-buffers' ),
	$stream_content,
	200,
	'reader-removable-output-buffers-are-cleared-before-exact-file-bytes'
);
reader_delivery_assert_stream_result(
    reader_delivery_run_stream_child( $stream_fixture, 'bytes=14-17' ),
    "\0\xFF\xFE\x80",
    206,
    'reader-local-stream-binary-range-is-byte-exact-in-isolated-child'
);
reader_delivery_assert_stream_result(
    reader_delivery_run_stream_child( $stream_fixture, 'bytes=14-' ),
    substr( $stream_content, 14 ),
    206,
    'reader-local-stream-open-range-is-byte-exact-in-isolated-child'
);
reader_delivery_assert_stream_result(
    reader_delivery_run_stream_child( $stream_fixture, 'bytes=-4' ),
    substr( $stream_content, -4 ),
    206,
    'reader-local-stream-suffix-range-is-byte-exact-in-isolated-child'
);
reader_delivery_assert_stream_result(
    reader_delivery_run_stream_child( $stream_fixture, 'bytes=0-1,4-6' ),
    $stream_content,
    200,
    'reader-local-stream-ignores-multiple-ranges-with-full-response'
);
reader_delivery_assert_stream_result(
    reader_delivery_run_stream_child( $stream_fixture, 'unsupported=0-1' ),
    $stream_content,
    200,
    'reader-local-stream-ignores-unsupported-range-unit'
);
reader_delivery_assert_stream_result(
    reader_delivery_run_stream_child( $inline_fixture, '', 'inline' ),
    reader_delivery_inline_content(),
    200,
    'reader-inline-stream-binary-content-is-byte-exact-in-isolated-child'
);
reader_delivery_assert_stream_result(
    reader_delivery_run_stream_child( $inline_fixture, 'bytes=0-5', 'inline' ),
    substr( reader_delivery_inline_content(), 0, 6 ),
    206,
    'reader-decrypted-buffer-range-is-byte-exact-after-full-decryption'
);
reader_delivery_assert_stream_result(
    reader_delivery_run_stream_child( $inline_fixture, 'bytes=0-5', 'inline', 'decrypt_failure' ),
    '|error:decryption_error',
    0,
    'reader-decryption-failure-emits-no-plaintext'
);
list( $range_status, $range_output, $range_error ) = reader_delivery_run_stream_child( $stream_fixture, 'bytes=999-' );
reader_delivery_assert( 0 === $range_status && '' === $range_error && '|status:416' === $range_output, 'reader-local-stream-invalid-range-is-denied-in-isolated-child' );
list( $range_status, $range_output, $range_error ) = reader_delivery_run_stream_child( $stream_fixture, 'bytes=8-4' );
reader_delivery_assert( 0 === $range_status && '' === $range_error && '|status:416' === $range_output, 'reader-local-stream-reversed-range-is-denied-in-isolated-child' );

reader_delivery_assert_drive_stream_result(
    reader_delivery_run_stream_child( $drive_fixture, '', 'drive' ),
    $drive_content,
    200,
    'reader-unencrypted-drive-streams-large-object-with-buffer-cap-one-byte'
);
reader_delivery_assert_drive_stream_result(
    reader_delivery_run_stream_child( $drive_fixture, 'bytes=14-20', 'drive' ),
    substr( $drive_content, 14, 7 ),
    206,
    'reader-drive-stream-range-is-byte-exact',
    '14-20'
);
reader_delivery_assert_drive_stream_result(
    reader_delivery_run_stream_child( $drive_fixture, 'bytes=14-', 'drive' ),
    substr( $drive_content, 14 ),
    206,
    'reader-drive-stream-open-range-is-byte-exact',
    '14-' . ( strlen( $drive_content ) - 1 )
);
reader_delivery_assert_drive_stream_result(
    reader_delivery_run_stream_child( $drive_fixture, 'bytes=-7', 'drive' ),
    substr( $drive_content, -7 ),
    206,
    'reader-drive-stream-suffix-range-is-byte-exact',
    ( strlen( $drive_content ) - 7 ) . '-' . ( strlen( $drive_content ) - 1 )
);
reader_delivery_assert_drive_stream_result(
    reader_delivery_run_stream_child( $drive_fixture, 'bytes=0-1,4-6', 'drive' ),
    $drive_content,
    200,
    'reader-drive-stream-ignores-multiple-ranges-with-full-response'
);
reader_delivery_assert_drive_stream_result(
    reader_delivery_run_stream_child( $drive_fixture, '', 'drive', 'truncated', 'Free Library: Google Drive reader stream ended before the advertised content length.' ),
    substr( $drive_content, 0, -1 ),
    200,
    'reader-drive-stream-closes-a-truncated-body-after-bounded-emission',
    'full',
    'Free Library: Google Drive reader stream ended before the advertised content length.'
);
$drive_bad_status = reader_delivery_run_stream_child( $drive_fixture, 'bytes=14-20', 'drive', 'status' );
reader_delivery_assert( 0 === $drive_bad_status[0] && false !== strpos( $drive_bad_status[1], '|error:gdrive_stream_status_mismatch' ) && false === strpos( $drive_bad_status[1], substr( $drive_content, 14, 7 ) ), 'reader-drive-status-mismatch-fails-before-bytes' );
reader_delivery_assert( false !== strpos( $drive_bad_status[1], '|drive_reads:0|drive_max_read:0|drive_last_read:0|drive_closed:1' ), 'reader-drive-status-mismatch-closes-unemitted-stream' );
$drive_bad_length = reader_delivery_run_stream_child( $drive_fixture, 'bytes=14-20', 'drive', 'length' );
reader_delivery_assert( 0 === $drive_bad_length[0] && false !== strpos( $drive_bad_length[1], '|error:gdrive_stream_length_mismatch' ) && false === strpos( $drive_bad_length[1], substr( $drive_content, 14, 7 ) ), 'reader-drive-content-length-mismatch-fails-before-bytes' );
$drive_bad_range = reader_delivery_run_stream_child( $drive_fixture, 'bytes=14-20', 'drive', 'content_range' );
reader_delivery_assert( 0 === $drive_bad_range[0] && false !== strpos( $drive_bad_range[1], '|error:gdrive_content_range_mismatch' ) && false === strpos( $drive_bad_range[1], substr( $drive_content, 14, 7 ) ), 'reader-drive-content-range-mismatch-fails-before-bytes' );
$drive_invalid_stream = reader_delivery_run_stream_child( $drive_fixture, '', 'drive', 'invalid' );
reader_delivery_assert( 0 === $drive_invalid_stream[0] && false !== strpos( $drive_invalid_stream[1], '|error:gdrive_stream_invalid' ) && false === strpos( $drive_invalid_stream[1], $drive_content ), 'reader-drive-invalid-stream-fails-before-bytes' );
$drive_unsatisfiable = reader_delivery_run_stream_child( $drive_fixture, 'bytes=999999999-', 'drive' );
reader_delivery_assert( 0 === $drive_unsatisfiable[0] && '|drive_reads:0|drive_max_read:0|drive_last_read:0|drive_closed:0|drive_requested:full|drive_opens:0|drive_downloads:0|decrypt_calls:0|status:416' === $drive_unsatisfiable[1], 'reader-drive-unsatisfiable-range-returns-416-without-opening-provider-stream' );

$drive_head = reader_delivery_run_stream_child( $drive_fixture, 'bytes=14-20', 'drive', 'head' );
reader_delivery_assert( 0 === $drive_head[0] && '|drive_reads:0|drive_max_read:0|drive_last_read:0|drive_closed:0|drive_requested:full|drive_opens:0|drive_downloads:0|decrypt_calls:0|status:206' === $drive_head[1], 'reader-drive-head-reads-nothing-from-drive' );

$encrypted_drive_success = reader_delivery_run_stream_child( $inline_fixture, '', 'drive-encrypted' );
reader_delivery_assert_drive_stream_result(
    $encrypted_drive_success,
    reader_delivery_inline_content(),
    200,
    'reader-encrypted-drive-streams-whole-object-before-decryption'
);
reader_delivery_assert( false !== strpos( $encrypted_drive_success[1], '|drive_opens:1|drive_downloads:0|decrypt_calls:1' ), 'reader-encrypted-drive-uses-the-authorized-stream-before-decrypting' );
$encrypted_drive_delayed_eof = reader_delivery_run_stream_child( $inline_fixture, '', 'drive-encrypted', 'delayed_eof' );
reader_delivery_assert_drive_stream_result(
	$encrypted_drive_delayed_eof,
	reader_delivery_inline_content(),
	200,
	'reader-encrypted-drive-accepts-delayed-eof-after-one-byte-probe'
);
reader_delivery_assert( false !== strpos( $encrypted_drive_delayed_eof[1], '|drive_last_read:1|drive_closed:1|drive_requested:full|drive_opens:1|drive_downloads:0|decrypt_calls:1' ), 'reader-encrypted-drive-delayed-eof-keeps-full-object-probe-and-decrypt-counts' );
reader_delivery_assert_drive_stream_result(
    reader_delivery_run_stream_child( $inline_fixture, 'bytes=0-5', 'drive-encrypted' ),
    substr( reader_delivery_inline_content(), 0, 6 ),
    206,
    'reader-encrypted-drive-range-is-byte-exact-after-whole-object-decryption',
    'full'
);
$encrypted_drive_decrypt_failure = reader_delivery_run_stream_child( $inline_fixture, 'bytes=0-5', 'drive-encrypted', 'decrypt_failure' );
reader_delivery_assert( 0 === $encrypted_drive_decrypt_failure[0] && false !== strpos( $encrypted_drive_decrypt_failure[1], '|error:decryption_error' ) && false === strpos( $encrypted_drive_decrypt_failure[1], 'reader-inline' ), 'reader-encrypted-drive-decryption-failure-emits-no-plaintext' );
reader_delivery_assert( false !== strpos( $encrypted_drive_decrypt_failure[1], '|drive_closed:1|drive_requested:full|drive_opens:1|drive_downloads:0|decrypt_calls:1' ), 'reader-encrypted-drive-authentication-failure-closes-the-full-object-stream' );
$encrypted_drive_length_drift = reader_delivery_run_stream_child( $inline_fixture, '', 'drive-encrypted', 'length' );
reader_delivery_assert( 0 === $encrypted_drive_length_drift[0] && false !== strpos( $encrypted_drive_length_drift[1], '|error:gdrive_stream_length_mismatch' ) && false === strpos( $encrypted_drive_length_drift[1], 'reader-inline' ), 'reader-encrypted-drive-length-drift-fails-before-decryption' );
reader_delivery_assert( false !== strpos( $encrypted_drive_length_drift[1], '|drive_reads:0|drive_max_read:0|drive_last_read:0|drive_closed:1|drive_requested:full|drive_opens:1|drive_downloads:0|decrypt_calls:0' ), 'reader-encrypted-drive-length-drift-closes-before-decryption' );
$encrypted_drive_object_growth = reader_delivery_run_stream_child( $inline_fixture, '', 'drive-encrypted', 'length_drift' );
reader_delivery_assert( 0 === $encrypted_drive_object_growth[0] && false !== strpos( $encrypted_drive_object_growth[1], '|error:gdrive_stream_length_mismatch' ) && false === strpos( $encrypted_drive_object_growth[1], 'reader-inline' ), 'reader-encrypted-drive-object-growth-fails-before-decryption' );
reader_delivery_assert( false !== strpos( $encrypted_drive_object_growth[1], '|drive_reads:0|drive_max_read:0|drive_last_read:0|drive_closed:1|drive_requested:full|drive_opens:1|drive_downloads:0|decrypt_calls:0' ), 'reader-encrypted-drive-object-growth-closes-before-decryption' );
$encrypted_drive_truncated = reader_delivery_run_stream_child( $inline_fixture, '', 'drive-encrypted', 'truncated' );
reader_delivery_assert( 0 === $encrypted_drive_truncated[0] && false !== strpos( $encrypted_drive_truncated[1], '|error:gdrive_stream_length_mismatch' ) && false === strpos( $encrypted_drive_truncated[1], 'reader-inline' ), 'reader-encrypted-drive-truncation-fails-before-decryption' );
reader_delivery_assert( false !== strpos( $encrypted_drive_truncated[1], '|drive_closed:1|drive_requested:full|drive_opens:1|drive_downloads:0|decrypt_calls:0' ), 'reader-encrypted-drive-truncation-closes-before-decryption' );
$encrypted_drive_overrun = reader_delivery_run_stream_child( $inline_fixture, '', 'drive-encrypted', 'overrun' );
reader_delivery_assert( 0 === $encrypted_drive_overrun[0] && false !== strpos( $encrypted_drive_overrun[1], '|error:gdrive_stream_length_mismatch' ) && false === strpos( $encrypted_drive_overrun[1], 'reader-inline' ), 'reader-encrypted-drive-overrun-fails-before-decryption' );
reader_delivery_assert( false !== strpos( $encrypted_drive_overrun[1], '|drive_last_read:1|drive_closed:1|drive_requested:full|drive_opens:1|drive_downloads:0|decrypt_calls:0' ), 'reader-encrypted-drive-overrun-uses-one-byte-probe-and-closes' );
$encrypted_drive_exception = reader_delivery_run_stream_child( $inline_fixture, '', 'drive-encrypted', 'read_exception' );
reader_delivery_assert( 0 === $encrypted_drive_exception[0] && false !== strpos( $encrypted_drive_exception[1], '|error:gdrive_stream_length_mismatch' ) && false === strpos( $encrypted_drive_exception[1], 'reader-inline' ), 'reader-encrypted-drive-stream-exception-fails-before-decryption' );
reader_delivery_assert( false !== strpos( $encrypted_drive_exception[1], '|drive_closed:1|drive_requested:full|drive_opens:1|drive_downloads:0|decrypt_calls:0' ), 'reader-encrypted-drive-stream-exception-closes-before-decryption' );

reader_delivery_reset( null, reader_delivery_version( array( 'source_value' => basename( $inline_fixture ), 'is_encrypted' => 1 ) ) );
$GLOBALS['reader_delivery_upload_basedir'] = dirname( $inline_fixture );
$GLOBALS['reader_delivery_buffer_max'] = 4;
$local_buffer_cap = $controller->stream_reader_asset( new Reader_Delivery_Request(
    array( 'id' => 111 ),
    array( 'media_cap' => Free_Library_Media_Capability::issue( reader_delivery_item(), 'reader', 'version', 111 ) )
) );
reader_delivery_assert( reader_delivery_error_is( $local_buffer_cap, 'reader_buffer_limit', 413 ) && 0 === $GLOBALS['reader_delivery_decrypt_calls'], 'reader-encrypted-local-limit-precedes-decryption-allocation' );

reader_delivery_reset( null, reader_delivery_version( array( 'source_type' => 'google_drive', 'source_value' => 'encrypted-fixture', 'is_encrypted' => 1 ) ) );
$GLOBALS['reader_delivery_drive_fixture'] = $inline_fixture;
$GLOBALS['reader_delivery_drive_authorized'] = true;
$GLOBALS['reader_delivery_buffer_max'] = 4;
$drive_buffer_cap = $controller->stream_reader_asset( new Reader_Delivery_Request(
    array( 'id' => 111 ),
    array( 'media_cap' => Free_Library_Media_Capability::issue( reader_delivery_item(), 'reader', 'version', 111 ) )
) );
reader_delivery_assert( reader_delivery_error_is( $drive_buffer_cap, 'reader_buffer_limit', 413 ) && 1 === $GLOBALS['reader_delivery_drive_details_calls'] && 0 === $GLOBALS['reader_delivery_drive_open_calls'] && 0 === $GLOBALS['reader_delivery_drive_download_calls'] && 0 === $GLOBALS['reader_delivery_decrypt_calls'], 'reader-encrypted-drive-limit-precedes-stream-and-decryption-allocation' );

// The reader payload names the file's bytes for the browser cache and gives the
// size it will receive, so a large PDF can load by range from the start.
// The key is keyed with the site secret; a local file adds its modification time.
$reader_identity_of = static function ( array $parts ) {
    return substr( hash_hmac( 'sha256', implode( "\n", $parts ), wp_salt( 'auth' ) ), 0, 32 );
};
$reader_identity = static function ( array $parts ) use ( $reader_identity_of, $stream_fixture ) {
    clearstatcache( true, $stream_fixture );
    $parts[] = 'mtime:' . filemtime( $stream_fixture );
    return $reader_identity_of( $parts );
};
$identity_version = array(
    'source_value' => basename( $stream_fixture ),
    'source_hash'  => str_repeat( 'b', 64 ),
);
reader_delivery_reset( $public_item, reader_delivery_version( $identity_version ) );
$GLOBALS['reader_delivery_upload_basedir'] = dirname( $stream_fixture );
$identity_response = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
$identity_fields   = $identity_response->data['version'];
$identity_key      = $reader_identity( array( '111', 'local_file', basename( $stream_fixture ), str_repeat( 'b', 64 ), '0' ) );
reader_delivery_assert( $identity_key === $identity_fields['content_key'] && 1 === preg_match( '/^[a-f0-9]{32}$/D', $identity_fields['content_key'] ), 'reader-content-key-is-a-token-independent-digest-of-the-version-bytes-identity' );
reader_delivery_assert( strlen( $stream_content ) === $identity_fields['file_size'], 'reader-unencrypted-local-file-reports-its-delivered-size' );
reader_delivery_assert( false === strpos( wp_json_encode( $identity_fields ), basename( $stream_fixture ) ), 'reader-file-identity-never-discloses-the-source-value' );
reader_delivery_assert(
    array() === array_filter(
        $identity_response->data['available_versions'],
        static function ( $choice ) {
            return array_key_exists( 'content_key', $choice ) || array_key_exists( 'file_size', $choice );
        }
    ),
    'reader-format-choices-carry-no-file-identity-or-size'
);
$GLOBALS['reader_delivery_current_user'] = 17;
$renewed_identity = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
reader_delivery_assert( $identity_key === $renewed_identity->data['version']['content_key'] && $renewed_identity->data['asset_url'] !== $identity_response->data['asset_url'], 'reader-content-key-survives-a-reissued-asset-link' );

foreach ( array(
    'top-level' => array( 'content_sha256' => str_repeat( 'c', 64 ) ),
    'private-import' => array( 'mcp_private_import' => array( 'content_sha256' => str_repeat( 'c', 64 ) ) ),
) as $metadata_label => $identity_metadata ) {
    reader_delivery_reset( $public_item, reader_delivery_version( array_merge( $identity_version, array( 'source_metadata' => wp_json_encode( $identity_metadata ) ) ) ) );
    $GLOBALS['reader_delivery_upload_basedir'] = dirname( $stream_fixture );
    $hashed_identity = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
    reader_delivery_assert(
        $reader_identity( array( '111', 'local_file', basename( $stream_fixture ), str_repeat( 'b', 64 ), '0', str_repeat( 'c', 64 ) ) ) === $hashed_identity->data['version']['content_key'],
        'reader-content-key-includes-the-recorded-content-digest-' . $metadata_label
    );
}
reader_delivery_reset( $public_item, reader_delivery_version( array_merge( $identity_version, array( 'source_metadata' => wp_json_encode( array( 'content_sha256' => 'not-a-digest' ) ) ) ) ) );
$GLOBALS['reader_delivery_upload_basedir'] = dirname( $stream_fixture );
$malformed_identity = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
reader_delivery_assert( $identity_key === $malformed_identity->data['version']['content_key'], 'reader-content-key-ignores-a-malformed-content-digest' );
clearstatcache( true, $stream_fixture );
$identity_plain_input = implode( "\n", array( '111', 'local_file', basename( $stream_fixture ), str_repeat( 'b', 64 ), '0', 'mtime:' . filemtime( $stream_fixture ) ) );
reader_delivery_assert( substr( hash( 'sha256', $identity_plain_input ), 0, 32 ) !== $identity_key, 'reader-content-key-cannot-be-confirmed-without-the-site-secret' );

// A file overwritten in place keeps its name; its modification time renews the key.
clearstatcache( true, $stream_fixture );
$identity_mtime = filemtime( $stream_fixture );
foreach ( array(
    'local-file'    => array( 'source_value' => basename( $stream_fixture ), 'source_hash' => str_repeat( 'b', 64 ) ),
    'media-library' => array( 'source_type' => 'media_library_id', 'source_value' => '55' ),
) as $mtime_label => $mtime_version ) {
    $mtime_keys = array();
    foreach ( array( $identity_mtime, $identity_mtime + 60 ) as $fixture_mtime ) {
        touch( $stream_fixture, $fixture_mtime );
        clearstatcache( true, $stream_fixture );
        reader_delivery_reset( $public_item, reader_delivery_version( $mtime_version ) );
        $GLOBALS['reader_delivery_upload_basedir']  = dirname( $stream_fixture );
        $GLOBALS['reader_delivery_attachments'][55] = $stream_fixture;
        $mtime_keys[] = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) )->data['version']['content_key'];
    }
    touch( $stream_fixture, $identity_mtime );
    clearstatcache( true, $stream_fixture );
    reader_delivery_assert( 2 === count( array_unique( $mtime_keys ) ) && 1 === preg_match( '/^[a-f0-9]{32}$/D', $mtime_keys[1] ), 'reader-content-key-changes-when-the-file-is-overwritten-in-place-' . $mtime_label );
}
reader_delivery_assert( $identity_key === $reader_identity( array( '111', 'local_file', basename( $stream_fixture ), str_repeat( 'b', 64 ), '0' ) ), 'reader-content-key-fixture-time-is-restored' );

// Drive is named by its recorded identity only; the reader never asks Drive.
reader_delivery_reset( $public_item, reader_delivery_version( array( 'source_type' => 'google_drive', 'source_value' => 'provider-fixture-id', 'source_hash' => str_repeat( 'd', 64 ) ) ) );
$drive_identity = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
reader_delivery_assert(
    $reader_identity_of( array( '111', 'google_drive', 'provider-fixture-id', str_repeat( 'd', 64 ), '0' ) ) === $drive_identity->data['version']['content_key']
        && 0 === $GLOBALS['reader_delivery_drive_instance_calls']
        && 0 === $GLOBALS['reader_delivery_drive_details_calls'],
    'reader-content-key-for-drive-has-no-modification-time-and-no-provider-call'
);

$reader_size_cases = array(
    'protected-local' => array( array( 'source_value' => 'private://reader-identity.pdf' ), strlen( $stream_content ) ),
    'media-library'   => array( array( 'source_type' => 'media_library_id', 'source_value' => '55' ), strlen( $stream_content ) ),
    'encrypted-local' => array( array( 'source_value' => basename( $stream_fixture ), 'is_encrypted' => 1 ), null ),
    'missing-local'   => array( array( 'source_value' => 'missing-reader-identity.pdf' ), null ),
    'traversal-local' => array( array( 'source_value' => '../outside.pdf' ), null ),
    'google-drive'    => array( array( 'source_type' => 'google_drive', 'source_value' => 'provider-fixture-id' ), null ),
);
foreach ( $reader_size_cases as $size_label => $size_case ) {
    reader_delivery_reset( $public_item, reader_delivery_version( $size_case[0] ) );
    $GLOBALS['reader_delivery_upload_basedir']                                   = dirname( $stream_fixture );
    $GLOBALS['reader_delivery_protected_paths']['private://reader-identity.pdf'] = $stream_fixture;
    $GLOBALS['reader_delivery_attachments'][55]                                  = $stream_fixture;
    $sized = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
    reader_delivery_assert( $sized instanceof WP_REST_Response && $size_case[1] === $sized->data['version']['file_size'], 'reader-file-size-' . $size_label );
    reader_delivery_assert( 0 === $GLOBALS['reader_delivery_drive_instance_calls'] && 0 === $GLOBALS['reader_delivery_drive_details_calls'], 'reader-file-size-never-calls-drive-' . $size_label );
}

// A range-only reader asks for many ranges; Drive is asked for the size once
// per five minutes, under a name that does not carry the provider ID.
reader_delivery_reset();
$GLOBALS['reader_delivery_drive_fixture'] = $drive_fixture;
$GLOBALS['reader_delivery_drive_authorized'] = true;
$drive_size_of     = static fn(): int => ( new Free_Library_Stored_File( true ) )->open( (object) array( 'source_type' => 'google_drive', 'source_value' => 'provider-fixture-id' ) )->size();
$first_drive_size  = $drive_size_of();
$second_drive_size = $drive_size_of();
$drive_size_write  = $GLOBALS['reader_delivery_transient_writes'][0] ?? array( '', null, 0 );
reader_delivery_assert( strlen( $drive_content ) === $first_drive_size && $first_drive_size === $second_drive_size && 1 === $GLOBALS['reader_delivery_drive_details_calls'], 'reader-drive-size-is-remembered-between-range-requests' );
reader_delivery_assert( 1 === count( $GLOBALS['reader_delivery_transient_writes'] ) && 300 === $drive_size_write[2] && 1 === preg_match( '/^free_library_drive_size_[a-f0-9]{32}$/D', $drive_size_write[0] ), 'reader-drive-size-is-remembered-for-five-minutes-under-a-digest-name' );
reader_delivery_assert_drive_stream_result(
    reader_delivery_run_stream_child( $drive_fixture, 'bytes=14-20', 'drive', 'cached_size' ),
    substr( $drive_content, 14, 7 ),
    206,
    'reader-drive-range-uses-the-remembered-size-without-a-metadata-call',
    '14-20'
);
$drive_size_unavailable = reader_delivery_run_stream_child( $drive_fixture, 'bytes=14-20', 'drive', 'details_unavailable' );
reader_delivery_assert( false !== strpos( $drive_size_unavailable[1], '|error:details_failed' ) && false === strpos( $drive_size_unavailable[1], substr( $drive_content, 14, 7 ) ), 'reader-drive-range-without-a-remembered-size-still-asks-drive' );

reader_delivery_reset( null, reader_delivery_version( array( 'source_type' => 'google_drive', 'source_value' => 'provider-fixture-id' ) ) );
$GLOBALS['reader_delivery_drive_fixture']    = $drive_fixture;
$GLOBALS['reader_delivery_drive_authorized'] = true;
$GLOBALS['reader_delivery_drive_fault']      = 'content_range';
$_SERVER['HTTP_RANGE']                       = 'bytes=14-20';
$drive_size_of();
$stale_drive_size = $controller->stream_reader_asset( new Reader_Delivery_Request( array( 'id' => 111 ), array( 'media_cap' => Free_Library_Media_Capability::issue( reader_delivery_item(), 'reader', 'version', 111 ) ) ) );
reader_delivery_assert( reader_delivery_error_is( $stale_drive_size, 'gdrive_content_range_mismatch', 502 ) && array() === $GLOBALS['reader_delivery_transients'], 'reader-drive-range-mismatch-forgets-the-remembered-size' );

reader_delivery_reset();
$GLOBALS['reader_delivery_item_read_result']['can_share'] = true;
$GLOBALS['reader_delivery_item_read_result']['can_edit'] = true;
$GLOBALS['reader_delivery_item_read_result']['sharing_token'] = 'must-not-leak';
$sharing_response = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
reader_delivery_assert( true === $sharing_response->data['item']['can_share'] && true === $sharing_response->data['item']['can_edit'] && ! array_key_exists( 'sharing_token', $sharing_response->data['item'] ), 'reader-reflects-canonical-owner-flags-without-copying-secrets' );

// A file that stays in its source.
$linked_bytes = "%PDF-1.7 accepted content\n";
foreach (
	array(
		array( '', $linked_bytes, 200 ),
		array( 'bytes=5-7', '1.7', 206 ),
		array( 'bytes=500-', '', 416 ),
	) as list( $range, $body, $status )
) {
	reader_delivery_assert_stream_result( reader_delivery_run_stream_child( 'unused', $range, 'linked' ), $body, $status, 'reader-linked-stream-' . $status );
}

reader_delivery_assert_stream_result( reader_delivery_run_stream_child( 'unused', '', 'linked', 'HEAD' ), '', 200, 'reader-linked-head-reads-nothing' );

list( $controller, $fixture ) = reader_delivery_linked();
$linked_metadata              = $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
reader_delivery_assert( strlen( $linked_bytes ) === $linked_metadata->data['version']['file_size'], 'reader-linked-metadata-size' );
reader_delivery_assert( array( 111 ) === array_column( $linked_metadata->data['available_versions'], 'id' ), 'reader-linked-version-is-offered' );
reader_delivery_assert( false === strpos( wp_json_encode( $linked_metadata->data ), LINKED_UUID ) && false === strpos( wp_json_encode( $linked_metadata->data ), $fixture->root ), 'reader-linked-metadata-names-no-link-or-path' );
$linked_key = $linked_metadata->data['version']['content_key'];
$fixture->write( $linked_bytes, 1700000900 );
list( $second ) = array( new Free_Library_REST_Reader_Controller() );
( new ReflectionProperty( $second, 'linked_files' ) )->setValue( $second, $fixture->service() );
reader_delivery_assert( $linked_key !== $second->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) )->data['version']['content_key'], 'reader-linked-content-key-moves-with-the-file' );

foreach ( array( 'changed' => array( 'library_file_changed', 409 ), 'missing' => array( 'library_file_missing', 404 ), 'unavailable' => array( 'library_file_unavailable', 503 ) ) as $state => list( $code, $status ) ) {
	list( $controller ) = reader_delivery_linked( $state );
	$refused            = $controller->stream_reader_asset( new Reader_Delivery_Request( array( 'id' => 111 ), array( 'media_cap' => Free_Library_Media_Capability::issue( reader_delivery_item(), 'reader', 'version', 111 ) ) ) );
	reader_delivery_assert( reader_delivery_error_is( $refused, $code, $status ), 'reader-linked-refuses-' . $state );
	reader_delivery_assert( reader_delivery_error_is( $controller->get_reader_version( new Reader_Delivery_Request( array( 'id' => 111 ) ) ), $code, $status ), 'reader-linked-metadata-says-' . $state );
}

list( $controller ) = reader_delivery_linked();
$refusing           = new Linked_Refusing_File();
( new ReflectionProperty( $controller, 'linked_files' ) )->setValue( $controller, $refusing );
$_SERVER['HTTP_RANGE']                     = 'bytes=2-5';
$GLOBALS['reader_delivery_last_status']    = 0;
$refused                                   = $controller->stream_reader_asset( new Reader_Delivery_Request( array( 'id' => 111 ), array( 'media_cap' => Free_Library_Media_Capability::issue( reader_delivery_item(), 'reader', 'version', 111 ) ) ) );
unset( $_SERVER['HTTP_RANGE'] );
reader_delivery_assert( reader_delivery_error_is( $refused, 'library_file_unavailable', 503 ) && 0 === $GLOBALS['reader_delivery_last_status'], 'reader-linked-sends-nothing-before-the-first-piece' );
reader_delivery_assert( array( 2, 4 ) === $refusing->asked && $refusing->closed, 'reader-linked-asks-for-the-range-and-lets-go' );

list( $controller, $fixture ) = reader_delivery_linked();
$GLOBALS['reader_delivery_items'][41] = reader_delivery_item( array( 'visibility' => 'private' ) );
$denied                              = $controller->stream_reader_asset( new Reader_Delivery_Request( array( 'id' => 111 ) ) );
reader_delivery_assert( is_wp_error( $denied ) && 403 === $denied->get_error_data()['status'] && 0 === $fixture->link_reads, 'reader-linked-access-is-checked-before-the-file' );

echo 'Reader delivery regression tests passed (' . (int) $GLOBALS['reader_delivery_assertions'] . " assertions).\n";

<?php
/**
 * Stand-ins for stored-file-delivery.test.php: WordPress, the policy of the two
 * routes, and a Google Drive that can misbehave. Loaded inside one request;
 * the case is in $GLOBALS['stored_case'].
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

final class WP_Error {
	public function __construct( private $code = '', private $message = '', private $data = null ) {}
	public function get_error_code() {
		return $this->code;
	}
	public function get_error_message() {
		return $this->message;
	}
	public function get_error_data() {
		return $this->data;
	}
}

final class Stored_File_Request implements ArrayAccess {
	public function get_param( $name ) {
		return null;
	}
	public function get_method() {
		return $_SERVER['REQUEST_METHOD'];
	}
	public function offsetExists( $offset ): bool {
		return 'id' === $offset || 'type' === $offset;
	}
	public function offsetGet( $offset ): mixed {
		return 'id' === $offset ? 111 : 'version';
	}
	public function offsetSet( $offset, $value ): void {}
	public function offsetUnset( $offset ): void {}
}

final class Free_Library_REST_API {
	public static function instance() {
		return new self();
	}
	public function get_namespace() {
		return 'free-library/v1';
	}
}

final class Free_Library_Download_Read_Context {
	public static function capture() {
		return new self();
	}
	public function read_version( $id ) {
		return $GLOBALS['stored_version'];
	}
}

final class Free_Library_Database {
	public static function instance() {
		return new self();
	}
	public function get_table_name( $name ) {
		return $name;
	}
}

final class Stored_File_Database {
	public $last_error = '';
	public function prepare( $query, ...$args ) {
		return $query;
	}
	public function get_row( $query ) {
		return str_contains( $query, 'item_versions' )
			? $GLOBALS['stored_version']
			: (object) array(
				'id'         => 41,
				'status'     => 'publish',
				'visibility' => 'public',
				'title'      => 'A stored file',
			);
	}
}
$GLOBALS['wpdb'] = new Stored_File_Database();

final class Free_Library_LMS_Projection_Classifier {
	public static function classify( $item ) {
		return array( 'kind' => 'standalone' );
	}
}

final class Free_Library_Policy_Service {
	public static function decide_item_content_read() {
		return array( 'allowed' => true );
	}
}

/** The server's own files: a reference is a name in the request's folder. */
final class Free_Library_Local_Storage {
	public function __construct( $initialize = true ) {}
	public static function is_protected_reference( $reference ) {
		return false;
	}
	public function get_path( $reference ) {
		$path = $GLOBALS['stored_case']['folder'] . '/' . $reference;
		return file_exists( $path ) ? $path : '';
	}
}

final class Stored_File_Drive_Details {
	public function __construct( private $size, private $type ) {}
	public function getSize() {
		return $this->size;
	}
	public function getMimeType() {
		return $this->type;
	}
}

final class Stored_File_Drive_Stream {
	private $position = 0;
	public function __construct( private string $content, private string $fault ) {}
	public function read( $length ) {
		$half = intdiv( strlen( $this->content ), 2 );
		if ( 'long-chunk' === $this->fault ) {
			$chunk          = substr( $this->content, $this->position, $length ) . 'more';
			$this->position = strlen( $this->content );
			return $chunk;
		}
		if ( 'throws' === $this->fault || 'stall' === $this->fault ) {
			if ( $this->position >= $half ) {
				if ( 'throws' === $this->fault ) {
					throw new RuntimeException( 'Drive stream failed.' );
				}
				return '';
			}
			$length = min( $length, $half - $this->position );
		}
		// Short reads, as a network gives.
		$chunk           = substr( $this->content, $this->position, min( $length, 'large' === ( $GLOBALS['stored_case']['file'] ?? '' ) ? 700000 : 7 ) );
		$this->position += strlen( $chunk );
		return $chunk;
	}
	public function eof() {
		return 'stall' !== $this->fault && $this->position >= strlen( $this->content );
	}
	public function close() {}
}

final class Free_Library_Google_Drive_API {
	public static function instance() {
		return new self();
	}
	private function fault(): string {
		return $GLOBALS['stored_case']['fault'] ?? '';
	}
	private function content(): string {
		return (string) file_get_contents( $GLOBALS['stored_case']['folder'] . '/stored.pdf' );
	}
	public function is_authorized() {
		return 'not-connected' !== $this->fault();
	}
	public function get_file_details( $file_id, $fields ) {
		if ( 'details-error' === $this->fault() || 'gone' === $this->fault() ) {
			return new WP_Error( 'get_details_failed', 'Drive did not answer.' );
		}
		return new Stored_File_Drive_Details(
			'no-size' === $this->fault() ? null : (string) strlen( $this->content() ),
			$GLOBALS['stored_case']['type'] ?? 'application/pdf'
		);
	}
	public function open_file_stream( $file_id, $start = null, $end = null ) {
		$fault = $this->fault();
		if ( 'stream-error' === $fault ) {
			return new WP_Error( 'gdrive_stream_failed', 'Google Drive stream failed with HTTP 500.' );
		}
		// The file grew after its size was asked for.
		$content = $this->content() . ( 'longer-file' === $fault ? str_repeat( '+', 20 ) : '' );
		$size    = strlen( $content );
		$ranged  = null !== $start;
		$first   = $ranged ? (int) $start : 0;
		$last    = null === $end ? $size - 1 : (int) $end;
		$body    = substr( $content, $first, $last - $first + 1 );
		$answer  = array(
			'status'         => $ranged ? 206 : 200,
			'content_length' => strlen( $body ),
			'content_range'  => $ranged ? "bytes $first-$last/$size" : '',
		);
		if ( 'status' === $fault ) {
			$answer['status'] = $ranged ? 200 : 206;
		} elseif ( 'length' === $fault ) {
			--$answer['content_length'];
		} elseif ( 'no-length' === $fault ) {
			$answer['content_length'] = 0;
		} elseif ( 'content-range' === $fault ) {
			$answer['content_range'] = 'bytes ' . ( $first + 1 ) . "-$last/$size";
		} elseif ( 'no-content-range' === $fault ) {
			$answer['content_range'] = '';
		} elseif ( 'range-on-whole' === $fault ) {
			$answer['content_range'] = "bytes $first-$last/$size";
		} elseif ( 'half' === $fault ) {
			$body = substr( $body, 0, intdiv( strlen( $body ), 2 ) );
		}
		$answer['stream'] = 'not-a-stream' === $fault ? new stdClass() : new Stored_File_Drive_Stream( $body, $fault );
		return $answer;
	}
}

function __( $text, $domain = null ) {
	return $text;
}
function esc_html__( $text, $domain = null ) {
	return $text;
}
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}
function sanitize_text_field( $value ) {
	return trim( (string) $value );
}
function sanitize_key( $value ) {
	return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) );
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
function trailingslashit( $value ) {
	return rtrim( (string) $value, '/' ) . '/';
}
function wp_upload_dir() {
	return array( 'basedir' => $GLOBALS['stored_case']['folder'] );
}
function wp_check_filetype( $filename ) {
	return array( 'type' => str_ends_with( (string) $filename, '.pdf' ) ? 'application/pdf' : false );
}
function get_attached_file( $id ) {
	// The media library keeps a path even when the file has gone.
	return $GLOBALS['stored_case']['folder'] . '/stored.pdf';
}
function apply_filters( $hook, $value ) {
	return str_starts_with( $hook, 'free_library_max_buffered_' ) ? ( $GLOBALS['stored_case']['limit'] ?? $value ) : $value;
}
function get_option( $name, $fallback = false ) {
	return 'free_library_encryption_key' === $name ? str_repeat( 'k', 32 ) : $fallback;
}
function get_transient( $key ) {
	return false;
}
function set_transient( $key, $value, $expiration ) {
	return true;
}
function delete_transient( $key ) {
	return true;
}
function get_current_user_id() {
	return 0;
}
function status_header( $status ) {
	http_response_code( (int) $status );
}
function nocache_headers() {
	header( 'Expires: Wed, 11 Jan 1984 05:00:00 GMT' );
}
function wp_die( $message, $status = 500 ) {
	http_response_code( (int) $status );
	echo 'wp_die: ' . $message;
	exit;
}
function free_library_get_request_share_token( $request ) {
	return '';
}
function free_library_audio_format_for_version( $version ) {
	return '';
}
function free_library_reader_format_for_version( $version ) {
	return 'pdf';
}
function free_library_reader_stored_format_for_version( $version ) {
	return 'pdf';
}

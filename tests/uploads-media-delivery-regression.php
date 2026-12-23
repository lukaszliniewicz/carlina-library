<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'MB_IN_BYTES', 1048576 );

const UPLOADS_MEDIA_DELIVERY_TIMEOUT_SECONDS = 5.0;

$GLOBALS['uploads_media_delivery_assertions'] = 0;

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

final class WP_REST_Server {
	const CREATABLE = 'CREATABLE';
	const DELETABLE = 'DELETABLE';
	const READABLE  = 'READABLE';
}

final class Uploads_Media_Delivery_Request implements ArrayAccess {
	private $route;
	private $params;
	private $method;
	private $headers;

	public function __construct( array $route, array $params = array(), $method = 'GET', array $headers = array() ) {
		$this->route   = $route;
		$this->params  = $params;
		$this->method  = $method;
		$this->headers = $headers;
	}

	public function get_param( $name ) {
		return $this->params[ $name ] ?? null;
	}

	/**
	 * Supply the standard WordPress request header accessor, with its name canonicalisation.
	 *
	 * @param string $key Requested header name.
	 * @return string|null The header, or null when the fixture sets none.
	 */
	public function get_header( $key ) {
		return $this->headers[ str_replace( '-', '_', strtolower( (string) $key ) ) ] ?? null;
	}

	public function get_method() {
		return $this->method;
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

final class Uploads_Media_Delivery_WPDB {
	public $prefix     = 'wp_';
	public $last_error = '';

	/**
	 * Expand the finite placeholders used by the delivery fixture.
	 *
	 * @param string $query SQL query.
	 * @param mixed  ...$args Placeholder values.
	 * @return string Expanded fixture query.
	 */
	public function prepare( $query, ...$args ) {
		$index = 0;
		return preg_replace_callback(
			'/%[dis]/',
			static function ( $placeholder_match ) use ( $args, &$index ) {
				$value = $args[ $index++ ];
				if ( '%d' === $placeholder_match[0] ) {
					return (string) (int) $value;
				}
				if ( '%i' === $placeholder_match[0] ) {
					return '`' . str_replace( '`', '``', (string) $value ) . '`';
				}
				return "'" . str_replace( "'", "''", (string) $value ) . "'";
			},
			$query
		);
	}

	public function get_var( $query ) {
		$this->last_error = '';
		if ( false !== strpos( $query, 'SHOW COLUMNS' ) ) {
			++$GLOBALS['uploads_media_delivery_readiness_probe_reads'];
			$observer = $GLOBALS['uploads_media_delivery_probe_observer'] ?? null;
			if ( is_callable( $observer ) ) {
				$observer();
			}
			$probe = $GLOBALS['uploads_media_delivery_readiness_probe'] ?? 'healthy';
			if ( 'error' === $probe ) {
				$this->last_error = 'synthetic_readiness_probe_failed';
				return null;
			}
			if ( 'throw' === $probe ) {
				throw new RuntimeException( 'Synthetic readiness probe failure.' );
			}
			if ( 'malformed' === $probe ) {
				return 1;
			}
			if ( 'absent' === $probe ) {
				return null;
			}
			return 'readiness_status';
		}

		if ( false !== strpos( $query, 'iarf_lms_media_sources' ) ) {
			return ! empty( $GLOBALS['uploads_media_delivery_lms_ready'] ) ? 1 : 0;
		}

		return 0;
	}

	/**
	 * Return the selected synthetic row or the requested fault envelope.
	 *
	 * @param string $query Prepared fixture query.
	 * @return mixed Synthetic row, missing row or malformed fixture value.
	 */
	public function get_row( $query ) {
		$this->last_error = '';
		if ( false !== strpos( $query, 'iarf_lms_courses' ) ) {
			return $GLOBALS['uploads_media_delivery_lms_course'] ?? null;
		}

		if ( false !== strpos( $query, 'free_library_item_versions' ) ) {
			++$GLOBALS['uploads_media_delivery_version_row_reads'];
			if ( 'version' === ( $GLOBALS['uploads_media_delivery_query_throw'] ?? '' ) ) {
				throw new RuntimeException( 'Synthetic version lookup failure.' );
			}
			if ( 'version' === ( $GLOBALS['uploads_media_delivery_query_fault'] ?? '' ) ) {
				$this->last_error = 'synthetic_version_read_failed';
				return null;
			}
			$version = $GLOBALS['uploads_media_delivery_version'] ?? null;
			$mapped  = $GLOBALS['uploads_media_delivery_mapped_version'] ?? null;
			if ( $mapped instanceof stdClass && preg_match( '/WHERE id = ([0-9]+)/', $query, $match ) && (int) $mapped->id === (int) $match[1] ) {
				$version = $mapped;
			}
			if ( ! is_object( $version ) ) {
				return $version;
			}
			if ( false !== strpos( $query, "version_role IN ('main','dub')" ) && ! in_array( $version->version_role ?? '', array( 'main', 'dub' ), true ) ) {
				return null;
			}
			if ( false !== strpos( $query, "version_role IN ('subtitle','transcript','translated_document')" ) && ! in_array( $version->version_role ?? '', array( 'subtitle', 'transcript', 'translated_document' ), true ) ) {
				return null;
			}
			if ( false !== strpos( $query, "readiness_status='ready'" ) && 'ready' !== ( $version->readiness_status ?? '' ) ) {
				return null;
			}
			if ( preg_match( '/WHERE id = ([0-9]+)/', $query, $match ) && (int) ( $version->id ?? 0 ) !== (int) $match[1] ) {
				return null;
			}
			$selected_columns = null;
			if ( 0 === strpos( $query, 'SELECT id, item_id, readiness_status FROM' ) ) {
				$selected_columns = array(
					'id'               => true,
					'item_id'          => true,
					'readiness_status' => true,
				);
			} elseif ( 0 === strpos( $query, 'SELECT id, item_id FROM' ) ) {
				$selected_columns = array(
					'id'      => true,
					'item_id' => true,
				);
			}
			if ( null !== $selected_columns ) {
				return (object) array_intersect_key( get_object_vars( $version ), $selected_columns );
			}
			return $version;
		}

		if ( false !== strpos( $query, 'free_library_item_translations' ) ) {
			++$GLOBALS['uploads_media_delivery_retired_table_reads'];
			throw new RuntimeException( 'Retired translation storage must never be queried.' );
		}

		if ( false !== strpos( $query, 'free_library_items' ) ) {
			return $GLOBALS['uploads_media_delivery_item'] ?? null;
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

/** Controlled alias boundary; actual persistence parsing has its own native/core proof. */
final class Free_Library_Translation_Retirement {
	public static function download_alias( int $id ): array|null|WP_Error {
		++$GLOBALS['uploads_media_delivery_alias_reads'];
		if ( 'alias' === ( $GLOBALS['uploads_media_delivery_query_throw'] ?? '' ) ) {
			throw new RuntimeException( 'Synthetic alias read failure.' );
		}
		if ( 'alias' === ( $GLOBALS['uploads_media_delivery_query_fault'] ?? '' ) ) {
			return new WP_Error( 'translation_download_unavailable', 'Synthetic finite failure.', array( 'status' => 503 ) );
		}
		$alias = $GLOBALS['uploads_media_delivery_alias'] ?? null;
		if ( null !== $alias ) {
			$valid = is_array( $alias ) && array_keys( $alias ) === array( 'item_id', 'version_id' ) && is_int( $alias['item_id'] ) && $alias['item_id'] > 0 && ( null === $alias['version_id'] || ( is_int( $alias['version_id'] ) && $alias['version_id'] > 0 ) );
			if ( ! $valid ) {
				return new WP_Error( 'translation_download_unavailable', 'Synthetic finite failure.', array( 'status' => 503 ) );
			}
		}
		return $alias;
	}
}

final class Free_Library_Database {
	public static function instance() {
		return new self();
	}

	public function get_table_name( $name ) {
		if ( 'translations' === $name ) {
			throw new RuntimeException( 'Retired translation table queried by delivery.' );
		}
		return 'wp_free_library_' . $name;
	}
}

final class Free_Library_Local_Storage {
	/**
	 * Record the initialization flag passed to the storage fixture.
	 *
	 * @param mixed $initialize Whether to initialize storage; defaults to true.
	 * @return void
	 */
	public function __construct( $initialize = true ) {
		$GLOBALS['uploads_media_delivery_local_storage_initialization_arguments'][] = $initialize;
	}

	public function get_path( $reference ) {
		return $GLOBALS['uploads_media_delivery_local_paths'][ (string) $reference ] ?? '';
	}
}

final class Uploads_Media_Delivery_Drive_Details {
	public function getSize() {
		return $GLOBALS['uploads_media_delivery_drive_declared_size'] ?? strlen( (string) $GLOBALS['uploads_media_delivery_drive_bytes'] );
	}

	public function getMimeType() {
		return $GLOBALS['uploads_media_delivery_drive_mime_type'] ?? 'application/pdf';
	}
}

final class Uploads_Media_Delivery_Drive_Stream {
	private $content;
	private $offset = 0;

	public function __construct( $content ) {
		$this->content = $content;
	}

	public function read( $length ) {
		if ( ! empty( $GLOBALS['uploads_media_delivery_drive_report_stream_calls'] ) ) {
			++$GLOBALS['uploads_media_delivery_drive_read_calls'];
		}

		$chunk         = substr( $this->content, $this->offset, $length );
		$this->offset += strlen( $chunk );

		return $chunk;
	}

	public function eof() {
		if ( ! empty( $GLOBALS['uploads_media_delivery_drive_report_stream_calls'] ) ) {
			++$GLOBALS['uploads_media_delivery_drive_eof_calls'];
		}

		return $this->offset >= strlen( $this->content );
	}

	/**
	 * Close the synthetic Drive stream.
	 *
	 * @return bool Whether the stream closed.
	 * @throws RuntimeException When the close-failure mode is selected.
	 */
	public function close() {
		++$GLOBALS['uploads_media_delivery_drive_close_calls'];

		if ( ! empty( $GLOBALS['uploads_media_delivery_drive_close_throws'] ) ) {
			throw new RuntimeException( 'Synthetic Drive close failure.' );
		}

		return true;
	}
}

final class Uploads_Media_Delivery_Drive_Throwing_Stream {
	private $throw_on;

	public function __construct( $throw_on ) {
		$this->throw_on = $throw_on;
	}

	public function read( $length ) {
		if ( 'read' === $this->throw_on ) {
			throw new RuntimeException( 'Synthetic Drive read failure.' );
		}

		return '';
	}

	public function eof() {
		if ( 'eof' === $this->throw_on ) {
			throw new RuntimeException( 'Synthetic Drive EOF failure.' );
		}

		return false;
	}
}

final class Free_Library_Google_Drive_API {
	public static function instance() {
		++$GLOBALS['uploads_media_delivery_drive_instances'];

		return new self();
	}

	public function is_authorized() {
		return true;
	}

	public function get_file_details( $source_value, $fields ) {
		++$GLOBALS['uploads_media_delivery_drive_detail_calls'];

		return new Uploads_Media_Delivery_Drive_Details();
	}

	public function open_file_stream( $source_value, $start = null, $end = null ) {
		++$GLOBALS['uploads_media_delivery_drive_open_calls'];
		$bytes         = (string) $GLOBALS['uploads_media_delivery_drive_bytes'];
		$size          = strlen( $bytes );
		$is_range      = null !== $start || null !== $end;
		$start         = $is_range ? (int) $start : 0;
		$end           = $is_range ? (int) $end : $size - 1;
		$content       = substr( $bytes, $start, $end - $start + 1 );
		$content_range = 'bytes ' . $start . '-' . $end . '/' . $size;
		if ( ! empty( $GLOBALS['uploads_media_delivery_drive_range_mismatch'] ) ) {
			$content_range = 'bytes 0-0/' . $size;
		}

		$stream = ! empty( $GLOBALS['uploads_media_delivery_drive_invalid_stream'] )
			? new stdClass()
			: ( ! empty( $GLOBALS['uploads_media_delivery_drive_throw_on'] )
				? new Uploads_Media_Delivery_Drive_Throwing_Stream( $GLOBALS['uploads_media_delivery_drive_throw_on'] )
				: new Uploads_Media_Delivery_Drive_Stream( $content ) );

		return array(
			'status'         => $GLOBALS['uploads_media_delivery_drive_status'] ?? ( $is_range ? 206 : 200 ),
			'content_length' => $GLOBALS['uploads_media_delivery_drive_content_length'] ?? strlen( $content ),
			'content_range'  => $content_range,
			'stream'         => $stream,
		);
	}

	public function download_file_content( $source_value ) {
		++$GLOBALS['uploads_media_delivery_drive_content_downloads'];

		return (string) $GLOBALS['uploads_media_delivery_drive_bytes'];
	}
}

final class Uploads_Media_Delivery_Growing_Local_Stream {
	public $context;

	private $offset = 0;

	public function stream_open( $path, $mode, $options, &$opened_path ) {
		return true;
	}

	public function stream_read( $length ) {
		$content       = (string) $GLOBALS['uploads_media_delivery_growing_local_content'];
		$chunk         = substr( $content, $this->offset, $length );
		$this->offset += strlen( $chunk );

		return $chunk;
	}

	public function stream_eof() {
		return $this->offset >= strlen( (string) $GLOBALS['uploads_media_delivery_growing_local_content'] );
	}

	public function stream_stat() {
		return $this->stat();
	}

	public function url_stat( $path, $flags ) {
		return $this->stat();
	}

	private function stat() {
		$size = (int) $GLOBALS['uploads_media_delivery_growing_local_declared_size'];

		return array(
			7      => $size,
			'size' => $size,
		);
	}
}

if ( ! in_array( 'uploads-growth', stream_get_wrappers(), true ) ) {
	stream_wrapper_register( 'uploads-growth', 'Uploads_Media_Delivery_Growing_Local_Stream' );
}

final class Free_Library_Media_Capability {
	public static function verify( $token, $item, $action, $resource_type, $resource_id ) {
		return 'valid-capability' === $token;
	}
	public static function verify_authority( $token, $item, $action, $resource_type, $resource_id ) {
		if ( 'agent-capability' === $token ) {
			return array( 'actor_id' => 42, 'oauth' => true );
		}
		return self::verify( $token, $item, $action, $resource_type, $resource_id ) ? array( 'actor_id' => 0, 'oauth' => false ) : null;
	}
	public static function requires_delegation( $token ): bool {
		return false;
	}
	public static function issue( $item, $action, $resource_type, $resource_id, $ttl = 0, $now = null, $share_token = '' ) {
		unset( $ttl, $now );
		$GLOBALS['uploads_media_delivery_issued_share_tokens'][] = (string) $share_token;
		return 'download' === $action && is_object( $item ) ? 'issued-' . $resource_type . '-' . $resource_id : '';
	}
}

final class Free_Library_LMS_Projection_Classifier {
	public static function classify( $item ) {
		return array(
			'kind'      => (string) ( $item->projection_kind ?? 'standalone' ),
			'course_id' => 71,
			'entity_type' => '',
		);
	}
}

final class IARF_LMS_Access_Policy {
	public static function can_manage( $course, $user_id ) {
		return (int) $user_id === (int) ( $course->manager_user_id ?? 0 );
	}

	public static function can_view_content( $course, $user_id ) {
		return false;
	}
}

final class IARF_LMS_Publication_Service {
	public function get_published_snapshot( $course_id ) {
		return null;
	}
}

final class Free_Library_LMS_Authoring_Adapter {
	public static $result = array();
	public static $calls  = array();

	public static function authorize_working_media_read( $course_id, $version_id, $user_id = null ) {
		self::$calls[] = array( (int) $course_id, (int) $version_id, (int) $user_id );
		return self::$result;
	}
}

/** An agent request is marked by a verified OAuth context; a browser request has none. */
final class Free_Library_OAuth_Context {
	public static function current() {
		$context = $GLOBALS['uploads_media_delivery_oauth_context'] ?? null;
		if ( 'unreadable' === $context ) {
			throw new RuntimeException( 'The companion context could not be inspected.' );
		}
		return $context;
	}
}

/** Records the principal a course-owned download is authorised for. */
final class Free_Library_Version_Navigation_Service {
	public function authorize_version( $version_id, $course_id, $principal_id ) {
		$GLOBALS['uploads_media_delivery_navigation_calls'][] = array( (int) $version_id, (int) $course_id, $principal_id );
		return in_array( $principal_id, $GLOBALS['uploads_media_delivery_navigation_members'] ?? $GLOBALS['uploads_media_delivery_course_members'] ?? array(), true )
			? clone $GLOBALS['uploads_media_delivery_version']
			: new WP_Error( 'version_not_authorized', 'Denied by the fixture.' );
	}
}

final class Free_Library_Version_TOC_Service {
	public function source_fingerprint( $record ) {
		return hash( 'sha256', (int) $record->id . '|' . (string) $record->source_value );
	}
}

/** The LMS's answer for a course-owned item: unavailable unless the fixture names a course member. */
final class IARF_LMS_Library_Gateway {
	const CONTRACT_VERSION = 1;

	public static function contract_version(): int {
		return 1;
	}

	public static function readiness(): array {
		return array(
			'contract_version'     => 1,
			'ready'                => true,
			'status'               => 'ready',
			'reason'               => 'ready',
			'installed_db_version' => '1',
			'required_db_version'  => '1',
		);
	}

	public static function authorize_projection( $course_id, $action, $user_id = null ): array {
		$GLOBALS['uploads_media_delivery_gateway_calls'][] = array( (int) $course_id, (string) $action, $user_id );
		$member = in_array( $user_id, $GLOBALS['uploads_media_delivery_course_members'] ?? array(), true );
		return array(
			'decision'              => $member ? 'allow' : 'unavailable',
			'reason'                => $member ? 'enrolled' : 'gateway_absent',
			'course_id'             => (int) $course_id,
			'published_revision_id' => 0,
		);
	}

	public static function canonical_url( $course_id, $user_id = 0 ): array {
		unset( $user_id );
		return array(
			'decision'              => 'unavailable',
			'reason'                => 'gateway_absent',
			'course_id'             => (int) $course_id,
			'published_revision_id' => 0,
			'url'                   => '',
		);
	}
}

function __( $text, $domain = null ) {
	return $text;
}

function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

function sanitize_file_name( $value ) {
	return preg_replace( '/[^A-Za-z0-9._-]/', '-', (string) $value );
}

function sanitize_text_field( $value ) {
	return trim( (string) $value );
}

function wp_unslash( $value ) {
	return $value;
}

function wp_check_filetype( $filename ) {
	return array( 'type' => preg_match( '/\.pdf$/i', (string) $filename ) ? 'application/pdf' : false );
}

function get_allowed_mime_types() {
	return array(
		'pdf'   => 'application/pdf',
		'epub'  => 'application/epub+zip',
		'html'  => 'text/html',
		'js'    => 'application/javascript',
		'mp4'   => 'video/mp4',
		'svg'   => 'image/svg+xml',
		'txt'   => 'text/plain',
		'vtt'   => 'text/vtt',
		'xml'   => 'application/xml',
		'xhtml' => 'application/xhtml+xml',
	);
}

function apply_filters( $hook, $value ) {
	if ( 'free_library_max_buffered_download_bytes' === $hook && ! empty( $GLOBALS['uploads_media_delivery_buffer_limit'] ) ) {
		return (int) $GLOBALS['uploads_media_delivery_buffer_limit'];
	}

	return $value;
}

function get_attached_file( $attachment_id ) {
	return $GLOBALS['uploads_media_delivery_attachments'][ (int) $attachment_id ] ?? '';
}

function free_library_decrypt( $content ) {
	++$GLOBALS['uploads_media_delivery_decrypt_calls'];
	if ( 0 !== strpos( (string) $content, 'enc:' ) ) {
		return new WP_Error( 'decrypt_failed', 'Fixture was not encrypted.', array( 'status' => 500 ) );
	}

	return substr( (string) $content, 4 );
}

function status_header( $status ) {
	$GLOBALS['uploads_media_delivery_status'] = (int) $status;
}

function nocache_headers() {
	++$GLOBALS['uploads_media_delivery_nocache_calls'];
}

function esc_url_raw( $url ) {
	return (string) $url;
}

function wp_safe_redirect( $url, $status = 302 ) {
	$parts                                      = parse_url( (string) $url );
	$safe                                       = is_array( $parts )
		&& in_array( strtolower( (string) ( $parts['scheme'] ?? '' ) ), array( 'http', 'https' ), true )
		&& 'library.invalid' === strtolower( (string) ( $parts['host'] ?? '' ) )
		&& ! isset( $parts['user'] );
	$GLOBALS['uploads_media_delivery_redirect'] = $safe ? (string) $url : 'https://library.invalid/wp-admin/';
	status_header( $status );

	return true;
}

function get_current_user_id() {
	++$GLOBALS['uploads_media_delivery_current_user_reads'];
	return (int) ( $GLOBALS['uploads_media_delivery_current_user'] ?? 0 );
}
function is_user_logged_in() {
	return ! empty( $GLOBALS['uploads_media_delivery_logged_in'] ); }

/**
 * Validate the fixture's browser session, as WordPress does for the logged_in cookie.
 *
 * @param string $cookie Cookie value; empty reads the request's own.
 * @param string $scheme Cookie scheme.
 * @return int|false The session's user ID, or false.
 */
function wp_validate_auth_cookie( $cookie = '', $scheme = '' ) {
	$GLOBALS['uploads_media_delivery_cookie_reads'][] = array( $cookie, $scheme );
	$user_id = (int) ( $GLOBALS['uploads_media_delivery_cookie_user'] ?? 0 );
	return $user_id > 0 ? $user_id : false;
}

function get_userdata( $user_id ) {
	$GLOBALS['uploads_media_delivery_userdata_reads'][] = (int) $user_id;
	return in_array( (int) $user_id, $GLOBALS['uploads_media_delivery_users'] ?? array(), true ) ? (object) array( 'ID' => (int) $user_id ) : false;
}

function user_can( $user_id, $capability ) {
	return in_array( $capability, $GLOBALS['uploads_media_delivery_user_caps'][ (int) $user_id ] ?? array(), true );
}

function iarf_user_is_approved( $user_id ) {
	return ! in_array( (int) $user_id, $GLOBALS['uploads_media_delivery_unapproved_users'] ?? array(), true );
}
function get_option( $name, $default = false ) {
	unset( $name );
	return ! empty( $GLOBALS['uploads_media_delivery_policy_allowed'] ) ? $default : 'members_only';
}

function free_library_user_can_edit_item( $item, $params = array(), $user_id = 0 ) {
	unset( $item, $params );
	return ! empty( $GLOBALS['uploads_media_delivery_editor'] )
		|| ( (int) $user_id > 0 && in_array( (int) $user_id, $GLOBALS['uploads_media_delivery_item_editors'] ?? array(), true ) );
}

function free_library_is_editor_or_admin() {
	++$GLOBALS['uploads_media_delivery_policy_calls'];
	$GLOBALS['uploads_media_delivery_policy_operations'][] = 'canonical';
	return ! empty( $GLOBALS['uploads_media_delivery_editor'] ) || ! empty( $GLOBALS['uploads_media_delivery_policy_allowed'] );
}

function free_library_get_request_share_token( $request ) {
	$token = trim( (string) $request->get_param( 'share_token' ) );
	$GLOBALS['uploads_media_delivery_policy_tokens'][] = $token;
	return $token;
}

function uploads_media_delivery_assert( $condition, $label, $count = true ) {
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $label . "\n" );
		exit( 1 );
	}

	if ( $count ) {
		++$GLOBALS['uploads_media_delivery_assertions'];
	}
}

function uploads_media_delivery_binary_fixture() {
	return "\x00\xff\x80A\nB\t\x7f";
}

/**
 * Reset fixture state or replace its database without resetting observations.
 *
 * @param string                           $root Root directory used to create local fixture paths.
 * @param Uploads_Media_Delivery_WPDB|null $replacement_database Optional replacement; keeps observations when provided.
 * @return void
 */
function uploads_media_delivery_reset( $root, $replacement_database = null ) {
	if ( null === $replacement_database ) {
		$GLOBALS['uploads_media_delivery_local_paths']                            = array(
			'protected-local://local'            => $root . '/local.pdf',
			'protected-local://binary'           => $root . '/local.bin',
			'protected-local://encrypted-local'  => $root . '/local.enc',
			'protected-local://encrypted-binary' => $root . '/local-binary.enc',
			'protected-local://growth'           => 'uploads-growth://encrypted',
		);
		$GLOBALS['uploads_media_delivery_local_storage_initialization_arguments'] = array();
		$GLOBALS['uploads_media_delivery_attachments']                            = array(
			88 => $root . '/media.pdf',
			91 => $root . '/media.bin',
			89 => $root . '/media.enc',
			92 => $root . '/media-binary.enc',
			90 => $root . '/media-invalid.enc',
		);
		$GLOBALS['uploads_media_delivery_drive_bytes']                            = 'drive-bytes';
		$GLOBALS['uploads_media_delivery_drive_mime_type']                        = 'application/pdf';
		$GLOBALS['uploads_media_delivery_drive_declared_size']                    = null;
		$GLOBALS['uploads_media_delivery_drive_content_length']                   = null;
		$GLOBALS['uploads_media_delivery_drive_status']                           = null;
		$GLOBALS['uploads_media_delivery_drive_invalid_stream']                   = false;
		$GLOBALS['uploads_media_delivery_drive_throw_on']                         = '';
		$GLOBALS['uploads_media_delivery_drive_content_downloads']                = 0;
		$GLOBALS['uploads_media_delivery_drive_detail_calls']                     = 0;
		$GLOBALS['uploads_media_delivery_drive_open_calls']                       = 0;
		$GLOBALS['uploads_media_delivery_drive_close_calls']                      = 0;
		$GLOBALS['uploads_media_delivery_drive_read_calls']                       = 0;
		$GLOBALS['uploads_media_delivery_drive_eof_calls']                        = 0;
		$GLOBALS['uploads_media_delivery_drive_report_stream_calls']              = false;
		$GLOBALS['uploads_media_delivery_drive_close_throws']                     = false;
		$GLOBALS['uploads_media_delivery_drive_range_mismatch']                   = false;
		$GLOBALS['uploads_media_delivery_drive_instances']                        = 0;
		$GLOBALS['uploads_media_delivery_decrypt_calls']                          = 0;
		$GLOBALS['uploads_media_delivery_status']                                 = 0;
		$GLOBALS['uploads_media_delivery_nocache_calls']                          = 0;
		$GLOBALS['uploads_media_delivery_redirect']                               = '';
		$GLOBALS['uploads_media_delivery_current_user']                           = 0;
		$GLOBALS['uploads_media_delivery_cookie_user']                            = 0;
		$GLOBALS['uploads_media_delivery_cookie_reads']                           = array();
		$GLOBALS['uploads_media_delivery_users']                                  = array( 9, 42 );
		$GLOBALS['uploads_media_delivery_userdata_reads']                         = array();
		$GLOBALS['uploads_media_delivery_user_caps']                              = array();
		$GLOBALS['uploads_media_delivery_unapproved_users']                       = array();
		$GLOBALS['uploads_media_delivery_oauth_context']                          = null;
		$GLOBALS['uploads_media_delivery_navigation_calls']                       = array();
		$GLOBALS['uploads_media_delivery_gateway_calls']                          = array();
		$GLOBALS['uploads_media_delivery_course_members']                         = array();
		$GLOBALS['uploads_media_delivery_navigation_members']                     = null;
		$GLOBALS['uploads_media_delivery_item_editors']                           = array();
		$GLOBALS['uploads_media_delivery_editor']                                 = false;
		$GLOBALS['uploads_media_delivery_policy_allowed']                         = false;
		$GLOBALS['uploads_media_delivery_policy_calls']                           = 0;
		$GLOBALS['uploads_media_delivery_policy_operations']                      = array();
		$GLOBALS['uploads_media_delivery_policy_tokens']                          = array();
		$GLOBALS['uploads_media_delivery_lms_ready']                              = false;
		Free_Library_LMS_Authoring_Adapter::$result                               = array(
			'decision' => 'deny',
			'reason'   => 'working_source_not_found',
		);
		Free_Library_LMS_Authoring_Adapter::$calls                                = array();
		$GLOBALS['uploads_media_delivery_buffer_limit']                           = 0;
		$GLOBALS['uploads_media_delivery_growing_local_content']                  = 'enc:local-secret!';
		$GLOBALS['uploads_media_delivery_growing_local_declared_size']            = 16;
		$GLOBALS['uploads_media_delivery_lms_course']                             = (object) array(
			'id'              => 71,
			'manager_user_id' => 9,
		);
		$GLOBALS['uploads_media_delivery_item']                                   = (object) array(
			'id'              => 17,
			'status'          => 'publish',
			'visibility'      => 'public',
			'access_level'    => 'default',
			'thumbnail_path'  => 'protected-local://cover',
			'og_image_path'   => 'protected-local://cover',
			'projection_kind' => 'standalone',
		);
		$GLOBALS['uploads_media_delivery_version']                                = (object) array(
			'id'                => 91,
			'item_id'           => 17,
			'version_role'      => 'main',
			'readiness_status'  => 'ready',
			'source_type'       => 'local_file',
			'source_value'      => 'protected-local://local',
			'is_encrypted'      => 0,
			'file_type'         => 'application/pdf',
			'original_filename' => 'fixture.pdf',
		);
		$GLOBALS['uploads_media_delivery_alias']                                  = null;
		$GLOBALS['uploads_media_delivery_mapped_version']                         = null;
		$GLOBALS['uploads_media_delivery_retired_table_reads']                    = 0;
		$GLOBALS['uploads_media_delivery_version_row_reads']                      = 0;
		$GLOBALS['uploads_media_delivery_readiness_probe_reads']                  = 0;
		$GLOBALS['uploads_media_delivery_current_user_reads']                     = 0;
		$GLOBALS['uploads_media_delivery_query_fault']                            = '';
		$GLOBALS['uploads_media_delivery_query_throw']                            = '';
		$GLOBALS['uploads_media_delivery_readiness_probe']                        = 'healthy';
		$GLOBALS['uploads_media_delivery_probe_observer']                         = null;
		$GLOBALS['uploads_media_delivery_alias_reads']                            = 0;
		unset( $_SERVER['HTTP_RANGE'] );
	}
	$GLOBALS['wpdb'] = null !== $replacement_database ? $replacement_database : new Uploads_Media_Delivery_WPDB();
}

/**
 * Start the selected synthetic output-buffer configuration.
 *
 * @param string $mode Output-buffer fixture mode.
 * @return void
 */
function uploads_media_delivery_output_buffers( $mode ) {
	if ( 'removable-buffers' === $mode ) {
		ob_start();
		echo 'Synthetic host prefix';
		ob_start();
		echo 'Synthetic removable prefix';
		return;
	}

	$close_modes = array( 'retained-buffer-close-check', 'retained-buffer-close-throws' );
	if ( ! in_array( $mode, array( 'retained-buffer', 'nested-retained-buffer' ), true ) && ! in_array( $mode, $close_modes, true ) ) {
		return;
	}

	$GLOBALS['uploads_media_delivery_drive_report_stream_calls'] = in_array( $mode, $close_modes, true );
	$GLOBALS['uploads_media_delivery_drive_close_throws']        = 'retained-buffer-close-throws' === $mode;
	ob_start( null, 0, PHP_OUTPUT_HANDLER_CLEANABLE | PHP_OUTPUT_HANDLER_FLUSHABLE );
	echo 'Synthetic host prefix';

	if ( 'nested-retained-buffer' === $mode ) {
		ob_start();
		echo 'Synthetic removable prefix';
	}
}

function uploads_media_delivery_version( $source, $encrypted ) {
	$version               = $GLOBALS['uploads_media_delivery_version'];
	$version->source_type  = $source;
	$version->is_encrypted = $encrypted ? 1 : 0;

	if ( 'local_file' === $source ) {
		$version->source_value = $encrypted ? 'protected-local://encrypted-local' : 'protected-local://local';
	} elseif ( 'media_library_id' === $source ) {
		$version->source_value = $encrypted ? 89 : 88;
	} elseif ( 'google_drive' === $source ) {
		$version->source_value = 'drive-fixture';
	}

	return $version;
}

function uploads_media_delivery_run_child( array $arguments ) {
	$descriptors = array(
		1 => array( 'pipe', 'w' ),
		2 => array( 'pipe', 'w' ),
	);
	$command     = array_merge( array( PHP_BINARY, __FILE__ ), $arguments );
	$process     = proc_open( $command, $descriptors, $pipes, null, null, array( 'bypass_shell' => true ) );
	uploads_media_delivery_assert( is_resource( $process ), 'uploads-media-delivery-child-starts', false );

	stream_set_blocking( $pipes[1], false );
	stream_set_blocking( $pipes[2], false );
	$stdout    = '';
	$stderr    = '';
	$deadline  = microtime( true ) + UPLOADS_MEDIA_DELIVERY_TIMEOUT_SECONDS;
	$status    = proc_get_status( $process );
	$timed_out = false;
	$signaled  = is_array( $status ) && ! empty( $status['signaled'] );

	while ( is_array( $status ) && ! empty( $status['running'] ) ) {
		$read     = array( $pipes[1], $pipes[2] );
		$write    = null;
		$except   = null;
		$selected = stream_select( $read, $write, $except, 0, 100000 );
		uploads_media_delivery_assert( false !== $selected, 'uploads-media-delivery-child-stream-select', false );

		foreach ( $read as $stream ) {
			$chunk = stream_get_contents( $stream );
			uploads_media_delivery_assert( false !== $chunk, 'uploads-media-delivery-child-stream-read', false );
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

		$status   = proc_get_status( $process );
		$signaled = $signaled || ! empty( $status['signaled'] );
	}

	$stdout_chunk = stream_get_contents( $pipes[1] );
	$stderr_chunk = stream_get_contents( $pipes[2] );
	uploads_media_delivery_assert( false !== $stdout_chunk && false !== $stderr_chunk, 'uploads-media-delivery-child-final-stream-read', false );
	$stdout .= $stdout_chunk;
	$stderr .= $stderr_chunk;
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	$exit_code          = proc_close( $process );
	$reported_exit_code = is_array( $status ) ? (int) ( $status['exitcode'] ?? -1 ) : -1;
	if ( -1 === $exit_code && $reported_exit_code >= 0 ) {
		$exit_code = $reported_exit_code;
	}

	uploads_media_delivery_assert( ! $timed_out, sprintf( 'uploads-media-delivery-child-timeout:%s|%s|%s|%s', $arguments[0] ?? '', $arguments[2] ?? '', $arguments[4] ?? '', $arguments[7] ?? '' ), false );
	uploads_media_delivery_assert( ! $signaled, 'uploads-media-delivery-child-signal', false );
	uploads_media_delivery_assert( 0 === $exit_code, 'uploads-media-delivery-child-exit', false );
	uploads_media_delivery_assert( '' === $stderr, 'uploads-media-delivery-child-stderr', false );

	return $stdout;
}

function uploads_media_delivery_remove_tree( $path ) {
	if ( ! is_dir( $path ) ) {
		return;
	}

	foreach ( array_diff( scandir( $path ), array( '.', '..' ) ) as $entry ) {
		$target = $path . '/' . $entry;
		is_dir( $target ) ? uploads_media_delivery_remove_tree( $target ) : unlink( $target );
	}
	rmdir( $path );
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-document-files.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-media-controller.php';
require_once __DIR__ . '/fixtures/linked-file-fixture.php';

function get_transient( $key ) {
	return $GLOBALS['uploads_media_delivery_transients'][ $key ] ?? false;
}
function set_transient( $key, $value, $seconds ) {
	$GLOBALS['uploads_media_delivery_transients'][ $key ] = $value;
	return true;
}

/**
 * A linked version on real files, with the controller reading through the fixture.
 *
 * @param string $state File state to set up.
 * @return array{0:Free_Library_REST_Uploads_Controller,1:Linked_Fixture}
 */
function uploads_media_delivery_linked( $state = 'ok' ) {
	$fixture                          = new Linked_Fixture();
	$fixture->link['item_version_id'] = 91;
	if ( 'changed' === $state ) {
		$fixture->write( 'other bytes', 1700000900 );
	} elseif ( 'empty' === $state ) {
		$fixture->write( '' );
		$fixture->accept();
		$fixture->link['item_version_id'] = 91;
	} elseif ( 'missing' === $state ) {
		unlink( $fixture->path() );
	} elseif ( 'unavailable' === $state ) {
		$fixture->configuration['folder'] = 'elsewhere';
	}
	$version               = $GLOBALS['uploads_media_delivery_version'];
	$version->source_type  = 'source_object';
	$version->source_value = LINKED_UUID;
	$controller            = new Free_Library_REST_Uploads_Controller();
	( new ReflectionProperty( Free_Library_REST_Downloads_Controller::class, 'linked_files' ) )->setValue( $controller, $fixture->service() );
	return array( $controller, $fixture );
}

if ( '--delivery' === ( $argv[1] ?? '' ) ) {
	$root         = (string) ( $argv[2] ?? '' );
	$source       = (string) ( $argv[3] ?? '' );
	$encrypted    = '1' === (string) ( $argv[4] ?? '' );
	$method       = (string) ( $argv[5] ?? 'GET' );
	$range        = (string) ( $argv[6] ?? '' );
	$buffer_limit = (int) ( $argv[7] ?? 0 );
	$buffer_mode  = (string) ( $argv[8] ?? '' );
	$reading_app  = (string) ( $argv[9] ?? '' );
	uploads_media_delivery_reset( $root );
	uploads_media_delivery_output_buffers( $buffer_mode );
	$GLOBALS['uploads_media_delivery_buffer_limit'] = $buffer_limit;
	$version                                        = uploads_media_delivery_version( $source, $encrypted );
	if ( 'google_drive' === $source && $encrypted ) {
		$GLOBALS['uploads_media_delivery_drive_bytes'] = 'enc:drive-bytes';
	}
	if ( 'local-binary' === $source ) {
		$version->source_type       = 'local_file';
		$version->source_value      = 'protected-local://binary';
		$version->file_type         = 'application/octet-stream';
		$version->original_filename = 'fixture.bin';
	} elseif ( 'local-encrypted-binary' === $source ) {
		$version->source_type       = 'local_file';
		$version->source_value      = 'protected-local://encrypted-binary';
		$version->file_type         = 'application/octet-stream';
		$version->original_filename = 'fixture.bin';
	} elseif ( 'media-binary' === $source ) {
		$version->source_type       = 'media_library_id';
		$version->source_value      = 91;
		$version->file_type         = 'application/octet-stream';
		$version->original_filename = 'fixture.bin';
	} elseif ( 'media-encrypted-binary' === $source ) {
		$version->source_type       = 'media_library_id';
		$version->source_value      = 92;
		$version->file_type         = 'application/octet-stream';
		$version->original_filename = 'fixture.bin';
	} elseif ( 'drive-binary' === $source ) {
		$version->source_type                              = 'google_drive';
		$version->file_type                                = 'application/octet-stream';
		$version->original_filename                        = 'fixture.bin';
		$GLOBALS['uploads_media_delivery_drive_bytes']     = uploads_media_delivery_binary_fixture();
		$GLOBALS['uploads_media_delivery_drive_mime_type'] = 'application/octet-stream';
	} elseif ( 'drive-encrypted-binary' === $source ) {
		$version->source_type                          = 'google_drive';
		$version->file_type                            = 'application/octet-stream';
		$version->original_filename                    = 'fixture.bin';
		$GLOBALS['uploads_media_delivery_drive_bytes'] = 'enc:' . uploads_media_delivery_binary_fixture();
	} elseif ( 'missing-media' === $source ) {
		$version->source_type  = 'media_library_id';
		$version->source_value = 404;
	} elseif ( 'media-decrypt-error' === $source ) {
		$version->source_type  = 'media_library_id';
		$version->source_value = 90;
	} elseif ( 'local-growth' === $source ) {
		$version->source_type  = 'local_file';
		$version->source_value = 'protected-local://growth';
	} elseif ( 'protected-traversal' === $source ) {
		$version->source_type  = 'local_file';
		$version->source_value = 'protected-local://../escape';
	} elseif ( 'unsupported' === $source ) {
		$version->source_type  = 'ftp';
		$version->source_value = 'ftp://example.invalid/file.pdf';
	} elseif ( 'safe-url' === $source ) {
		$version->source_type  = 'url';
		$version->source_value = 'https://library.invalid/files/safe.pdf';
	} elseif ( 'unsafe-url' === $source ) {
		$version->source_type  = 'url';
		$version->source_value = 'http://127.0.0.1/private';
	} elseif ( 'drive-mismatch' === $source ) {
		$version->source_type                                   = 'google_drive';
		$GLOBALS['uploads_media_delivery_drive_range_mismatch'] = true;
	} elseif ( 'drive-declared-oversize' === $source ) {
		$version->source_type                                  = 'google_drive';
		$GLOBALS['uploads_media_delivery_drive_bytes']         = 'enc:drive-bytes';
		$GLOBALS['uploads_media_delivery_drive_declared_size'] = 16;
	} elseif ( 'drive-body-over-cap' === $source ) {
		$version->source_type                                   = 'google_drive';
		$GLOBALS['uploads_media_delivery_drive_bytes']          = 'enc:drive-content!';
		$GLOBALS['uploads_media_delivery_drive_declared_size']  = 16;
		$GLOBALS['uploads_media_delivery_drive_content_length'] = 16;
	} elseif ( 'drive-truncated' === $source ) {
		$version->source_type                                   = 'google_drive';
		$GLOBALS['uploads_media_delivery_drive_bytes']          = 'enc:short';
		$GLOBALS['uploads_media_delivery_drive_declared_size']  = 16;
		$GLOBALS['uploads_media_delivery_drive_content_length'] = 16;
	} elseif ( 'drive-length-mismatch' === $source ) {
		$version->source_type                                   = 'google_drive';
		$GLOBALS['uploads_media_delivery_drive_bytes']          = 'enc:drive-bytes';
		$GLOBALS['uploads_media_delivery_drive_declared_size']  = 15;
		$GLOBALS['uploads_media_delivery_drive_content_length'] = 14;
	} elseif ( 'drive-status-mismatch' === $source ) {
		$version->source_type                           = 'google_drive';
		$GLOBALS['uploads_media_delivery_drive_bytes']  = 'enc:drive-bytes';
		$GLOBALS['uploads_media_delivery_drive_status'] = 206;
	} elseif ( 'drive-invalid-stream' === $source ) {
		$version->source_type                                   = 'google_drive';
		$GLOBALS['uploads_media_delivery_drive_bytes']          = 'enc:drive-bytes';
		$GLOBALS['uploads_media_delivery_drive_invalid_stream'] = true;
	} elseif ( 'drive-read-throws' === $source || 'drive-eof-throws' === $source ) {
		$version->source_type                             = 'google_drive';
		$GLOBALS['uploads_media_delivery_drive_bytes']    = 'enc:drive-bytes';
		$GLOBALS['uploads_media_delivery_drive_throw_on'] = 'drive-read-throws' === $source ? 'read' : 'eof';
	}
	if ( '' !== $range ) {
		$_SERVER['HTTP_RANGE'] = $range;
	}
	$delivery_controller = str_starts_with( $source, 'linked' ) ? uploads_media_delivery_linked( 'linked-empty' === $source ? 'empty' : 'ok' )[0] : new Free_Library_REST_Uploads_Controller();
	register_shutdown_function(
		static function () {
			if ( '' !== $GLOBALS['uploads_media_delivery_redirect'] ) {
				echo 'redirect:' . $GLOBALS['uploads_media_delivery_redirect'];
			}
			if ( ! empty( $GLOBALS['uploads_media_delivery_drive_report_stream_calls'] ) ) {
				echo '|closed:' . (int) $GLOBALS['uploads_media_delivery_drive_close_calls'];
				echo '|read:' . (int) $GLOBALS['uploads_media_delivery_drive_read_calls'];
				echo '|eof:' . (int) $GLOBALS['uploads_media_delivery_drive_eof_calls'];
			}
			echo '|status:' . (int) $GLOBALS['uploads_media_delivery_status'];
		}
	);
	$delivery_request = new Uploads_Media_Delivery_Request(
		array(
			'type' => 'version',
			'id'   => 91,
		),
		array(),
		$method
	);
	if ( '' !== $reading_app ) {
		// 'allowed': the current user may download. 'cookie': only a browser session says so.
		$GLOBALS['uploads_media_delivery_policy_allowed'] = 'allowed' === $reading_app;
		$GLOBALS['uploads_media_delivery_cookie_user']    = 'cookie' === $reading_app ? 42 : 0;
		$GLOBALS['uploads_media_delivery_current_user']   = 0;
		$response = $delivery_controller->deliver_to_reading_app( $delivery_request );
	} else {
		$response = $delivery_controller->download_encrypted_file( $delivery_request );
	}
	if ( is_wp_error( $response ) ) {
		echo 'error:' . $response->get_error_code() . ':' . (int) ( $response->get_error_data()['status'] ?? 0 );
	}
	exit( 0 );
}

if ( '--cover' === ( $argv[1] ?? '' ) ) {
	$root = (string) ( $argv[2] ?? '' );
	$mode = (string) ( $argv[3] ?? '' );
	uploads_media_delivery_reset( $root );
	uploads_media_delivery_output_buffers( $mode );
	$GLOBALS['uploads_media_delivery_policy_allowed']                         = true;
	$GLOBALS['uploads_media_delivery_local_paths']['protected-local://cover'] = $root . '/cover.gif';
	$item       = $GLOBALS['uploads_media_delivery_item'];
	$capability = '';
	if ( 'invalid-image' === $mode ) {
		$GLOBALS['uploads_media_delivery_local_paths']['protected-local://cover'] = $root . '/cover.txt';
	} elseif ( 'traversal' === $mode ) {
		$item->thumbnail_path = 'protected-local://../cover.gif';
	} elseif ( 'capability' === $mode ) {
		$item->status     = 'draft';
		$item->visibility = 'private';
		$capability       = 'valid-capability';
	} elseif ( 'owned-denied' === $mode ) {
		$item->projection_kind                            = 'owned';
		$capability                                       = 'valid-capability';
		$GLOBALS['uploads_media_delivery_policy_allowed'] = false;
	}
	register_shutdown_function(
		static function () {
			if ( ! empty( $GLOBALS['uploads_media_delivery_drive_report_stream_calls'] ) ) {
				echo '|closed:' . (int) $GLOBALS['uploads_media_delivery_drive_close_calls'];
				echo '|read:' . (int) $GLOBALS['uploads_media_delivery_drive_read_calls'];
				echo '|eof:' . (int) $GLOBALS['uploads_media_delivery_drive_eof_calls'];
			}
			echo '|status:' . (int) $GLOBALS['uploads_media_delivery_status'];
		}
	);
	$response = ( new Free_Library_REST_Media_Controller() )->serve_item_cover(
		new Uploads_Media_Delivery_Request(
			array(
				'id'      => 17,
				'profile' => 'thumbnail',
			),
			array( 'media_cap' => $capability )
		)
	);
	if ( is_wp_error( $response ) ) {
		echo 'error:' . $response->get_error_code() . ':' . (int) ( $response->get_error_data()['status'] ?? 0 );
	}
	exit( 0 );
}

$root = sys_get_temp_dir() . '/free-library-uploads-media-delivery-' . bin2hex( random_bytes( 8 ) );
uploads_media_delivery_assert( mkdir( $root, 0700, true ), 'uploads-media-delivery-temp-root-created' );
register_shutdown_function(
	static function () use ( $root ) {
		uploads_media_delivery_remove_tree( $root );
	}
);
uploads_media_delivery_assert( false !== file_put_contents( $root . '/local.pdf', 'local-bytes' ), 'uploads-media-delivery-local-fixture-created' );
uploads_media_delivery_assert( false !== file_put_contents( $root . '/local.bin', uploads_media_delivery_binary_fixture() ), 'uploads-media-delivery-local-binary-fixture-created' );
uploads_media_delivery_assert( false !== file_put_contents( $root . '/local.enc', 'enc:local-secret' ), 'uploads-media-delivery-encrypted-local-fixture-created' );
uploads_media_delivery_assert( false !== file_put_contents( $root . '/local-binary.enc', 'enc:' . uploads_media_delivery_binary_fixture() ), 'uploads-media-delivery-encrypted-local-binary-fixture-created' );
uploads_media_delivery_assert( false !== file_put_contents( $root . '/media.pdf', 'media-bytes' ), 'uploads-media-delivery-media-fixture-created' );
uploads_media_delivery_assert( false !== file_put_contents( $root . '/media.bin', uploads_media_delivery_binary_fixture() ), 'uploads-media-delivery-media-binary-fixture-created' );
uploads_media_delivery_assert( false !== file_put_contents( $root . '/media.enc', 'enc:media-secret' ), 'uploads-media-delivery-encrypted-media-fixture-created' );
uploads_media_delivery_assert( false !== file_put_contents( $root . '/media-binary.enc', 'enc:' . uploads_media_delivery_binary_fixture() ), 'uploads-media-delivery-encrypted-media-binary-fixture-created' );
uploads_media_delivery_assert( false !== file_put_contents( $root . '/media-invalid.enc', 'not-encrypted' ), 'uploads-media-delivery-invalid-encrypted-media-fixture-created' );
$cover_gif_bytes = base64_decode( 'R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==', true );
uploads_media_delivery_assert( false !== file_put_contents( $root . '/cover.gif', $cover_gif_bytes ), 'uploads-media-delivery-image-fixture-created' );
uploads_media_delivery_assert( false !== file_put_contents( $root . '/cover.txt', 'not-an-image' ), 'uploads-media-delivery-invalid-image-fixture-created' );

uploads_media_delivery_assert( 'local-bytes|status:200' === uploads_media_delivery_run_child( array( '--delivery', $root, 'local_file', '0', 'GET', '' ) ), 'uploads-local-unencrypted-delivery' );
uploads_media_delivery_assert( 'Synthetic host prefixerror:media_output_buffer_unavailable:500|status:500' === uploads_media_delivery_run_child( array( '--delivery', $root, 'local_file', '0', 'GET', '', '0', 'retained-buffer' ) ), 'uploads-local-output-buffer-refusal-stops-get' );
uploads_media_delivery_assert( 'Synthetic host prefixerror:media_output_buffer_unavailable:500|status:500' === uploads_media_delivery_run_child( array( '--delivery', $root, 'local_file', '0', 'HEAD', '', '0', 'nested-retained-buffer' ) ), 'uploads-local-output-buffer-refusal-stops-head-after-clearing-removable-inner-buffer' );
uploads_media_delivery_assert( 'Synthetic host prefixerror:media_output_buffer_unavailable:500|status:500' === uploads_media_delivery_run_child( array( '--delivery', $root, 'local_file', '0', 'GET', 'bytes=9999-', '0', 'retained-buffer' ) ), 'uploads-local-output-buffer-refusal-stops-range-error-path' );
uploads_media_delivery_assert( 'Synthetic host prefixerror:media_output_buffer_unavailable:500|status:500' === uploads_media_delivery_run_child( array( '--delivery', $root, 'local_file', '1', 'GET', '', '0', 'retained-buffer' ) ), 'uploads-local-encrypted-output-buffer-refusal-stops-memory-content-path' );
uploads_media_delivery_assert( 'cal|status:206' === uploads_media_delivery_run_child( array( '--delivery', $root, 'local_file', '0', 'GET', 'bytes=2-4' ) ), 'uploads-local-unencrypted-range-delivery' );
uploads_media_delivery_assert( uploads_media_delivery_binary_fixture() . '|status:200' === uploads_media_delivery_run_child( array( '--delivery', $root, 'local-binary', '0', 'GET', '' ) ), 'uploads-local-binary-delivery-preserves-nul-and-non-utf8-bytes' );
uploads_media_delivery_assert( substr( uploads_media_delivery_binary_fixture(), 1, 5 ) . '|status:206' === uploads_media_delivery_run_child( array( '--delivery', $root, 'local-binary', '0', 'GET', 'bytes=1-5' ) ), 'uploads-local-binary-range-preserves-exact-bytes' );
uploads_media_delivery_assert( '|status:200' === uploads_media_delivery_run_child( array( '--delivery', $root, 'local_file', '0', 'HEAD', '' ) ), 'uploads-local-head-delivery' );
uploads_media_delivery_assert( 'local-secret|status:200' === uploads_media_delivery_run_child( array( '--delivery', $root, 'local_file', '1', 'GET', '' ) ), 'uploads-local-encrypted-decrypts-before-delivery' );
uploads_media_delivery_assert( uploads_media_delivery_binary_fixture() . '|status:200' === uploads_media_delivery_run_child( array( '--delivery', $root, 'local-encrypted-binary', '1', 'GET', '' ) ), 'uploads-local-buffered-decrypted-binary-preserves-nul-and-non-utf8-bytes' );
uploads_media_delivery_assert( 'error:download_buffer_limit:413|status:0' === uploads_media_delivery_run_child( array( '--delivery', $root, 'local_file', '1', 'GET', '', '15' ) ), 'uploads-local-encrypted-oversize-fails-before-buffering' );
uploads_media_delivery_assert( 'error:download_buffer_limit:413|status:0' === uploads_media_delivery_run_child( array( '--delivery', $root, 'local-growth', '1', 'GET', '', '16' ) ), 'uploads-local-encrypted-growth-is-capped-by-bounded-reader' );
uploads_media_delivery_assert( 'error:encrypted_range_unsupported:415|status:0' === uploads_media_delivery_run_child( array( '--delivery', $root, 'local_file', '1', 'HEAD', '' ) ), 'uploads-local-encrypted-head-is-rejected-without-decryption' );
uploads_media_delivery_assert( 'media-bytes|status:200' === uploads_media_delivery_run_child( array( '--delivery', $root, 'media_library_id', '0', 'GET', '' ) ), 'uploads-media-library-unencrypted-delivery' );
uploads_media_delivery_assert( uploads_media_delivery_binary_fixture() . '|status:200' === uploads_media_delivery_run_child( array( '--delivery', $root, 'media-binary', '0', 'GET', '' ) ), 'uploads-media-library-binary-delivery-preserves-nul-and-non-utf8-bytes' );
uploads_media_delivery_assert( 'media-secret|status:200' === uploads_media_delivery_run_child( array( '--delivery', $root, 'media_library_id', '1', 'GET', '' ) ), 'uploads-media-library-encrypted-decrypts-before-delivery' );
uploads_media_delivery_assert( uploads_media_delivery_binary_fixture() . '|status:200' === uploads_media_delivery_run_child( array( '--delivery', $root, 'media-encrypted-binary', '1', 'GET', '' ) ), 'uploads-media-library-buffered-decrypted-binary-preserves-nul-and-non-utf8-bytes' );
uploads_media_delivery_assert( 'error:download_buffer_limit:413|status:0' === uploads_media_delivery_run_child( array( '--delivery', $root, 'media_library_id', '1', 'GET', '', '15' ) ), 'uploads-media-library-encrypted-oversize-fails-before-buffering' );
uploads_media_delivery_assert( 'media-secret|status:200' === uploads_media_delivery_run_child( array( '--delivery', $root, 'media_library_id', '1', 'GET', '', '16' ) ), 'uploads-media-library-encrypted-exact-buffer-boundary-delivers' );
uploads_media_delivery_assert( 'error:encrypted_range_unsupported:415|status:0' === uploads_media_delivery_run_child( array( '--delivery', $root, 'media_library_id', '1', 'HEAD', '' ) ), 'uploads-media-library-encrypted-head-is-rejected-without-decryption' );
// A reading app: the session cookie counts for nothing, and an encrypted file is sent whole.
uploads_media_delivery_assert( 'local-secret|status:200' === uploads_media_delivery_run_child( array( '--delivery', $root, 'local_file', '1', 'GET', 'bytes=2-4', '0', '', 'allowed' ) ), 'reading-app-encrypted-range-is-ignored' );
uploads_media_delivery_assert( '|status:200' === uploads_media_delivery_run_child( array( '--delivery', $root, 'local_file', '1', 'HEAD', '', '0', '', 'allowed' ) ), 'reading-app-encrypted-head' );
uploads_media_delivery_assert( 'cal|status:206' === uploads_media_delivery_run_child( array( '--delivery', $root, 'local_file', '0', 'GET', 'bytes=2-4', '0', '', 'allowed' ) ), 'reading-app-unencrypted-range' );
uploads_media_delivery_assert( 'error:download_forbidden:403|status:0' === uploads_media_delivery_run_child( array( '--delivery', $root, 'local_file', '0', 'GET', '', '0', '', 'cookie' ) ), 'reading-app-ignores-the-browser-session' );
uploads_media_delivery_assert( 'error:decrypt_failed:500|status:0' === uploads_media_delivery_run_child( array( '--delivery', $root, 'media-decrypt-error', '1', 'GET', '' ) ), 'uploads-media-library-encrypted-decryption-errors-propagate' );
uploads_media_delivery_assert( 'ive|status:206' === uploads_media_delivery_run_child( array( '--delivery', $root, 'google_drive', '0', 'GET', 'bytes=2-4' ) ), 'uploads-drive-unencrypted-range-delivery-validates-provider-response' );
uploads_media_delivery_assert( 'Synthetic host prefixerror:media_output_buffer_unavailable:500|status:500' === uploads_media_delivery_run_child( array( '--delivery', $root, 'google_drive', '0', 'HEAD', '', '0', 'retained-buffer' ) ), 'uploads-drive-output-buffer-refusal-stops-head' );
uploads_media_delivery_assert( 'Synthetic host prefixerror:media_output_buffer_unavailable:500|closed:1|read:0|eof:0|status:500' === uploads_media_delivery_run_child( array( '--delivery', $root, 'google_drive', '0', 'GET', '', '0', 'retained-buffer-close-check' ) ), 'uploads-drive-output-buffer-refusal-closes-open-stream-before-reading' );
uploads_media_delivery_assert( 'Synthetic host prefixerror:media_output_buffer_unavailable:500|closed:1|read:0|eof:0|status:500' === uploads_media_delivery_run_child( array( '--delivery', $root, 'google_drive', '0', 'GET', '', '0', 'retained-buffer-close-throws' ) ), 'uploads-drive-output-buffer-close-throw-preserves-header-refusal' );
uploads_media_delivery_assert( 'Synthetic host prefixerror:media_output_buffer_unavailable:500|status:500' === uploads_media_delivery_run_child( array( '--delivery', $root, 'drive-read-throws', '0', 'GET', '', '0', 'retained-buffer' ) ), 'uploads-drive-output-buffer-refusal-preserves-primary-error-without-optional-close-or-body-read' );
uploads_media_delivery_assert( 'drive-bytes|status:200' === uploads_media_delivery_run_child( array( '--delivery', $root, 'google_drive', '0', 'GET', '', '0', 'removable-buffers' ) ), 'uploads-drive-removable-output-buffers-clear-before-delivery' );
uploads_media_delivery_assert( '|status:200' === uploads_media_delivery_run_child( array( '--delivery', $root, 'google_drive', '0', 'HEAD', '' ) ), 'uploads-drive-unencrypted-head-delivery' );
uploads_media_delivery_assert( uploads_media_delivery_binary_fixture() . '|status:200' === uploads_media_delivery_run_child( array( '--delivery', $root, 'drive-binary', '0', 'GET', '' ) ), 'uploads-drive-binary-delivery-preserves-nul-and-non-utf8-bytes' );
uploads_media_delivery_assert( substr( uploads_media_delivery_binary_fixture(), 1, 5 ) . '|status:206' === uploads_media_delivery_run_child( array( '--delivery', $root, 'drive-binary', '0', 'GET', 'bytes=1-5' ) ), 'uploads-drive-binary-range-preserves-exact-bytes' );
uploads_media_delivery_assert( 'error:gdrive_content_range_mismatch:502|status:0' === uploads_media_delivery_run_child( array( '--delivery', $root, 'drive-mismatch', '0', 'GET', 'bytes=2-4' ) ), 'uploads-drive-rejects-mismatched-provider-range' );
uploads_media_delivery_assert( 'drive-bytes|status:200' === uploads_media_delivery_run_child( array( '--delivery', $root, 'google_drive', '1', 'GET', '' ) ), 'uploads-encrypted-drive-decrypts-before-delivery' );
uploads_media_delivery_assert( uploads_media_delivery_binary_fixture() . '|status:200' === uploads_media_delivery_run_child( array( '--delivery', $root, 'drive-encrypted-binary', '1', 'GET', '' ) ), 'uploads-drive-buffered-decrypted-binary-preserves-nul-and-non-utf8-bytes' );
uploads_media_delivery_assert( 'drive-bytes|status:200' === uploads_media_delivery_run_child( array( '--delivery', $root, 'google_drive', '1', 'GET', '', '15' ) ), 'uploads-encrypted-drive-exact-buffer-boundary-delivers' );
uploads_media_delivery_assert( 'error:download_buffer_limit:413|status:0' === uploads_media_delivery_run_child( array( '--delivery', $root, 'google_drive', '1', 'GET', '', '14' ) ), 'uploads-encrypted-drive-oversize-fails-before-buffering' );
uploads_media_delivery_assert( 'error:download_buffer_limit:413|status:0' === uploads_media_delivery_run_child( array( '--delivery', $root, 'drive-declared-oversize', '1', 'GET', '', '15' ) ), 'uploads-encrypted-drive-declared-oversize-fails-before-opening-provider-stream' );
uploads_media_delivery_assert( 'error:download_buffer_limit:413|status:0' === uploads_media_delivery_run_child( array( '--delivery', $root, 'drive-body-over-cap', '1', 'GET', '', '16' ) ), 'uploads-encrypted-drive-actual-body-over-cap-fails-before-decryption' );
uploads_media_delivery_assert( 'error:gdrive_stream_length_mismatch:502|status:0' === uploads_media_delivery_run_child( array( '--delivery', $root, 'drive-truncated', '1', 'GET', '', '16' ) ), 'uploads-encrypted-drive-truncation-fails-closed' );
uploads_media_delivery_assert( 'error:gdrive_stream_length_mismatch:502|status:0' === uploads_media_delivery_run_child( array( '--delivery', $root, 'drive-length-mismatch', '1', 'GET', '', '16' ) ), 'uploads-encrypted-drive-header-length-mismatch-fails-closed' );
uploads_media_delivery_assert( 'error:gdrive_stream_status_mismatch:502|status:0' === uploads_media_delivery_run_child( array( '--delivery', $root, 'drive-status-mismatch', '1', 'GET', '', '16' ) ), 'uploads-encrypted-drive-status-mismatch-fails-closed' );
uploads_media_delivery_assert( 'error:gdrive_stream_invalid:502|status:0' === uploads_media_delivery_run_child( array( '--delivery', $root, 'drive-invalid-stream', '1', 'GET', '', '16' ) ), 'uploads-encrypted-drive-invalid-provider-stream-fails-closed' );
uploads_media_delivery_assert( 'error:gdrive_stream_invalid:502|status:0' === uploads_media_delivery_run_child( array( '--delivery', $root, 'drive-read-throws', '1', 'GET', '', '16' ) ), 'uploads-encrypted-drive-read-throwable-fails-closed' );
uploads_media_delivery_assert( 'error:gdrive_stream_invalid:502|status:0' === uploads_media_delivery_run_child( array( '--delivery', $root, 'drive-eof-throws', '1', 'GET', '', '16' ) ), 'uploads-encrypted-drive-eof-throwable-fails-closed' );
uploads_media_delivery_assert( 'error:encrypted_range_unsupported:415|status:0' === uploads_media_delivery_run_child( array( '--delivery', $root, 'google_drive', '1', 'GET', 'bytes=0-1' ) ), 'uploads-encrypted-drive-rejects-range' );
uploads_media_delivery_assert( 'error:encrypted_range_unsupported:415|status:0' === uploads_media_delivery_run_child( array( '--delivery', $root, 'google_drive', '1', 'HEAD', '' ) ), 'uploads-encrypted-drive-rejects-head' );
uploads_media_delivery_assert( 'error:file_not_found:404|status:0' === uploads_media_delivery_run_child( array( '--delivery', $root, 'missing-media', '0', 'GET', '' ) ), 'uploads-missing-media-reference-fails-closed' );
uploads_media_delivery_assert( 'error:file_not_found:404|status:0' === uploads_media_delivery_run_child( array( '--delivery', $root, 'protected-traversal', '0', 'GET', '' ) ), 'uploads-protected-local-traversal-fails-closed' );
uploads_media_delivery_assert( 'error:unsupported_source:415|status:0' === uploads_media_delivery_run_child( array( '--delivery', $root, 'unsupported', '0', 'GET', '' ) ), 'uploads-unsupported-source-fails-closed' );
uploads_media_delivery_assert( 'redirect:https://library.invalid/files/safe.pdf|status:302' === uploads_media_delivery_run_child( array( '--delivery', $root, 'safe-url', '0', 'GET', '' ) ), 'uploads-safe-url-redirect-is-preserved' );
uploads_media_delivery_assert( 'redirect:https://library.invalid/wp-admin/|status:302' === uploads_media_delivery_run_child( array( '--delivery', $root, 'unsafe-url', '0', 'GET', '' ) ), 'uploads-unsafe-url-redirect-is-safe-fallback' );
uploads_media_delivery_assert( base64_decode( 'R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==', true ) . '|status:200' === uploads_media_delivery_run_child( array( '--cover', $root, 'valid' ) ), 'media-protected-local-cover-delivery' );
uploads_media_delivery_assert( 'Synthetic host prefixerror:media_output_buffer_unavailable:500|status:500' === uploads_media_delivery_run_child( array( '--cover', $root, 'retained-buffer' ) ), 'media-cover-output-buffer-refusal-stops-delivery' );
uploads_media_delivery_assert( 'Synthetic host prefixerror:media_output_buffer_unavailable:500|status:500' === uploads_media_delivery_run_child( array( '--cover', $root, 'nested-retained-buffer' ) ), 'media-cover-output-buffer-refusal-clears-removable-inner-buffer' );
uploads_media_delivery_assert( 0 === strcmp( $cover_gif_bytes . '|status:200', uploads_media_delivery_run_child( array( '--cover', $root, 'removable-buffers' ) ) ), 'media-cover-removable-output-buffers-clear-before-delivery' );
uploads_media_delivery_assert( 'error:invalid_cover:415|status:0' === uploads_media_delivery_run_child( array( '--cover', $root, 'invalid-image' ) ), 'media-invalid-cover-image-fails-closed' );
uploads_media_delivery_assert( 'error:cover_not_found:404|status:0' === uploads_media_delivery_run_child( array( '--cover', $root, 'traversal' ) ), 'media-cover-traversal-fails-closed' );
uploads_media_delivery_assert( base64_decode( 'R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==', true ) . '|status:200' === uploads_media_delivery_run_child( array( '--cover', $root, 'capability' ) ), 'media-cover-capability-bypasses-legacy-standalone-policy' );
uploads_media_delivery_assert( 'error:cover_not_found:404|status:0' === uploads_media_delivery_run_child( array( '--cover', $root, 'owned-denied' ) ), 'media-cover-owned-lms-current-policy-denial-wins-over-capability' );

uploads_media_delivery_reset( $root );
$controller                                     = ( new ReflectionClass( 'Free_Library_REST_Uploads_Controller' ) )->newInstanceWithoutConstructor();
$GLOBALS['uploads_media_delivery_current_user'] = 9;
$GLOBALS['uploads_media_delivery_lms_ready']    = false;
uploads_media_delivery_assert(
	false === $controller->check_download_permissions(
		new Uploads_Media_Delivery_Request(
			array(
				'type' => 'version',
				'id'   => 91,
			),
			array( 'lms_course_id' => 71 )
		)
	),
	'uploads-lms-unready-version-is-denied'
);
uploads_media_delivery_assert( 0 === $GLOBALS['uploads_media_delivery_policy_calls'], 'uploads-lms-unready-version-never-falls-through-to-standalone-policy' );

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_item']->projection_kind = 'owned';
$GLOBALS['uploads_media_delivery_version']->item_id      = 17;
$GLOBALS['uploads_media_delivery_policy_allowed']        = false;
uploads_media_delivery_assert(
	false === $controller->check_download_permissions(
		new Uploads_Media_Delivery_Request(
			array(
				'type' => 'version',
				'id'   => 91,
			),
			array( 'media_cap' => 'valid-capability' )
		)
	),
	'uploads-owned-lms-current-policy-denial-wins-over-capability'
);
uploads_media_delivery_assert( 0 === $GLOBALS['uploads_media_delivery_policy_calls'], 'uploads-owned-lms-capability-revalidates-before-standalone policy helpers' );
uploads_media_delivery_assert( array() === $GLOBALS['uploads_media_delivery_policy_operations'], 'uploads-owned-lms-capability-remains-on-the-LMS-first-path' );

$translation_lookup  = new ReflectionMethod( $controller, 'get_download_version' );
$translation_request = new Uploads_Media_Delivery_Request(
	array(
		'type' => 'translation',
		'id'   => 91,
	)
);
uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_version']->version_role   = 'subtitle';
$GLOBALS['uploads_media_delivery_alias']                   = array(
	'item_id'    => 19,
	'version_id' => 102,
);
$GLOBALS['uploads_media_delivery_mapped_version']          = clone $GLOBALS['uploads_media_delivery_version'];
$GLOBALS['uploads_media_delivery_mapped_version']->id      = 102;
$GLOBALS['uploads_media_delivery_mapped_version']->item_id = 19;
$collision = $translation_lookup->invoke( $controller, $translation_request );
uploads_media_delivery_assert( is_wp_error( $collision ) && 'translation_download_ambiguous' === $collision->get_error_code() && 409 === $collision->get_error_data()['status'], 'translation-route-refuses-cross-item-numeric-collision' );
uploads_media_delivery_assert( false === $controller->check_download_permissions( $translation_request ) && 0 === $GLOBALS['uploads_media_delivery_policy_calls'] && 0 === $GLOBALS['uploads_media_delivery_drive_instances'], 'translation-collision-never-selects-another-item-policy-or-provider' );
$GLOBALS['uploads_media_delivery_alias']['item_id']             = 17;
$GLOBALS['uploads_media_delivery_mapped_version']->item_id      = 17;
$GLOBALS['uploads_media_delivery_mapped_version']->source_value = $GLOBALS['uploads_media_delivery_version']->source_value;
$same_source_collision = $translation_lookup->invoke( $controller, $translation_request );
uploads_media_delivery_assert( is_wp_error( $same_source_collision ) && 'translation_download_ambiguous' === $same_source_collision->get_error_code(), 'translation-route-does-not-infer-identity-from-equal-item-and-source' );
$legacy_reads = $GLOBALS['uploads_media_delivery_alias_reads'];
$canonical    = $translation_lookup->invoke(
	$controller,
	new Uploads_Media_Delivery_Request(
		array(
			'type' => 'version',
			'id'   => 91,
		)
	)
);
uploads_media_delivery_assert( $canonical === $GLOBALS['uploads_media_delivery_version'] && $legacy_reads === $GLOBALS['uploads_media_delivery_alias_reads'], 'canonical-version-route-is-independent-of-legacy-collision' );
$GLOBALS['uploads_media_delivery_version']->version_role = 'main';
$legacy_only = $translation_lookup->invoke( $controller, $translation_request );
uploads_media_delivery_assert( $legacy_only === $GLOBALS['uploads_media_delivery_mapped_version'], 'main-version-id-does-not-steal-reviewed-alias-identity' );
$GLOBALS['uploads_media_delivery_policy_allowed'] = true;
uploads_media_delivery_assert( true === $controller->check_download_permissions( $translation_request ) && 1 === $GLOBALS['uploads_media_delivery_policy_calls'], 'reviewed-alias-uses-the-canonical-content-policy' );

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_version']->version_role = 'subtitle';
uploads_media_delivery_assert( $GLOBALS['uploads_media_delivery_version'] === $translation_lookup->invoke( $controller, $translation_request ), 'unambiguous-historical-version-link-retains-its-exact-identity' );

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_version']->version_role = 'translation';
$direct_role_alias                                       = $translation_lookup->invoke( $controller, $translation_request );
uploads_media_delivery_assert(
	is_wp_error( $direct_role_alias ) && 'file_not_found' === $direct_role_alias->get_error_code(),
	'direct translation-download lookup refuses a row carrying the retired role alias'
);

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_version']->version_role        = 'main';
$GLOBALS['uploads_media_delivery_alias']                        = array(
	'item_id'    => 17,
	'version_id' => 102,
);
$GLOBALS['uploads_media_delivery_mapped_version']               = clone $GLOBALS['uploads_media_delivery_version'];
$GLOBALS['uploads_media_delivery_mapped_version']->id           = 102;
$GLOBALS['uploads_media_delivery_mapped_version']->version_role = 'translation';
$mapped_role_alias = $translation_lookup->invoke( $controller, $translation_request );
uploads_media_delivery_assert(
	is_wp_error( $mapped_role_alias ) && 'file_not_found' === $mapped_role_alias->get_error_code(),
	'mapped translation-download lookup refuses a row carrying the retired role alias'
);
uploads_media_delivery_assert(
	0 === $GLOBALS['uploads_media_delivery_policy_calls'] && 0 === $GLOBALS['uploads_media_delivery_drive_instances'],
	'refused direct and mapped role aliases never reach policy or provider access'
);

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_version']->version_role     = 'subtitle';
$GLOBALS['uploads_media_delivery_version']->readiness_status = 'quarantined';
$unready = $translation_lookup->invoke( $controller, $translation_request );
uploads_media_delivery_assert( is_wp_error( $unready ) && 'file_not_found' === $unready->get_error_code(), 'translation-route-refuses-unready-version-without-fallback' );
$GLOBALS['uploads_media_delivery_version'] = null;
$absent                                    = $translation_lookup->invoke( $controller, $translation_request );
uploads_media_delivery_assert( is_wp_error( $absent ) && 'file_not_found' === $absent->get_error_code(), 'translation-route-clean-absence-is-not-an-identity' );

foreach ( array( 'version', 'alias' ) as $failed_table ) {
	foreach ( array( 'fault', 'throw' ) as $failure ) {
		uploads_media_delivery_reset( $root );
		$GLOBALS['uploads_media_delivery_version']->version_role = 'subtitle';
		$GLOBALS[ 'uploads_media_delivery_query_' . $failure ]   = $failed_table;
		$failed = $translation_lookup->invoke( $controller, $translation_request );
		uploads_media_delivery_assert( is_wp_error( $failed ) && 'translation_download_unavailable' === $failed->get_error_code() && 503 === $failed->get_error_data()['status'], 'translation-' . $failed_table . '-' . $failure . '-is-finite-and-unavailable' );
		uploads_media_delivery_assert( false === $controller->check_download_permissions( $translation_request ) && 0 === $GLOBALS['uploads_media_delivery_policy_calls'] && 0 === $GLOBALS['uploads_media_delivery_drive_instances'], 'translation-' . $failed_table . '-' . $failure . '-never-grants-policy-or-provider-access' );
	}
}

foreach ( array(
	false,
	array(),
	array(
		'item_id'    => true,
		'version_id' => 102,
	),
	array(
		'item_id'    => 17,
		'version_id' => '102suffix',
	),
) as $malformed_alias ) {
	uploads_media_delivery_reset( $root );
	$GLOBALS['uploads_media_delivery_alias'] = $malformed_alias;
	$malformed                               = $translation_lookup->invoke( $controller, $translation_request );
	uploads_media_delivery_assert( is_wp_error( $malformed ) && 'translation_download_unavailable' === $malformed->get_error_code(), 'translation-route-rejects-malformed-alias-envelope' );
}

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_version']->version_role = 'main';
$GLOBALS['uploads_media_delivery_alias']                 = array(
	'item_id'    => 17,
	'version_id' => null,
);
$placeholder_alias                                       = $translation_lookup->invoke( $controller, $translation_request );
uploads_media_delivery_assert( is_wp_error( $placeholder_alias ) && 'file_not_found' === $placeholder_alias->get_error_code(), 'source-less-alias-never-invents-a-canonical-file' );
$GLOBALS['uploads_media_delivery_version']->version_role = 'subtitle';
$GLOBALS['uploads_media_delivery_alias']['version_id']   = 91;
uploads_media_delivery_assert( $GLOBALS['uploads_media_delivery_version'] === $translation_lookup->invoke( $controller, $translation_request ), 'explicit-alias-can-prove-equal-numeric-identity' );
$GLOBALS['uploads_media_delivery_alias']['item_id'] = 19;
$item_drift = $translation_lookup->invoke( $controller, $translation_request );
uploads_media_delivery_assert( is_wp_error( $item_drift ) && 'translation_download_unavailable' === $item_drift->get_error_code(), 'alias-item-drift-cannot-grant-another-item' );
uploads_media_delivery_assert( 0 === $GLOBALS['uploads_media_delivery_retired_table_reads'], 'alias-resolution-never-reads-retired-storage' );

foreach ( array( '', '0', ' NULL ', 'undefined' ) as $placeholder ) {
	uploads_media_delivery_reset( $root );
	$GLOBALS['uploads_media_delivery_version']->version_role = 'subtitle';
	$GLOBALS['uploads_media_delivery_version']->source_value = $placeholder;
	$empty_source = $translation_lookup->invoke( $controller, $translation_request );
	uploads_media_delivery_assert( is_wp_error( $empty_source ) && 'file_not_found' === $empty_source->get_error_code(), 'translation-route-does-not-deliver-source-placeholders' );
}

$downloads_source        = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-downloads-controller.php' );
$uploads_source          = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php' );
$permission_source_start = strpos( $downloads_source, 'public function check_download_permissions' );
$permission_source       = false === $permission_source_start ? '' : substr( $downloads_source, $permission_source_start, strpos( $downloads_source, 'private function can_access_current_lms_version', $permission_source_start ) - $permission_source_start );
uploads_media_delivery_assert( 1 === preg_match_all( '/decide_item_content_download\s*\(/', $permission_source ), 'uploads-generic-permission-branch-uses-content-download-policy-once' );
uploads_media_delivery_assert( false === strpos( $permission_source, 'free_library_can_user_access_item' ), 'uploads-generic-permission-branch-does-not-bypass-policy-service' );
$current_permission_start  = strpos( $downloads_source, 'private function can_access_current_lms_version' );
$current_permission_end    = false === $current_permission_start ? false : strpos( $downloads_source, 'private function lms_version_authority_is_ready', $current_permission_start );
$current_permission_source = false === $current_permission_start || false === $current_permission_end ? '' : substr( $downloads_source, $current_permission_start, $current_permission_end - $current_permission_start );
uploads_media_delivery_assert( false !== strpos( $current_permission_source, 'Free_Library_LMS_Authoring_Adapter::authorize_working_media_read' ), 'uploads-working-permission-uses-authoring-adapter' );
foreach ( array( 'iarf_lms_courses', 'iarf_lms_course_languages', 'iarf_lms_media_sources', 'iarf_lms_media_tracks' ) as $mutable_table ) {
	uploads_media_delivery_assert( false === strpos( $current_permission_source, $mutable_table ), 'uploads-working-permission-does-not-read-' . $mutable_table );
}

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_policy_allowed'] = true;
foreach ( array(
	'item'        => 17,
	'translation' => 91,
	'version'     => 91,
) as $route_type => $route_id ) {
	uploads_media_delivery_reset( $root );
	if ( 'translation' === $route_type ) {
		$GLOBALS['uploads_media_delivery_version']->version_role = 'subtitle';
	}
	$GLOBALS['uploads_media_delivery_policy_allowed'] = true;
	uploads_media_delivery_assert(
		true === $controller->check_download_permissions(
			new Uploads_Media_Delivery_Request(
				array(
					'type' => $route_type,
					'id'   => $route_id,
				)
			)
		),
		'uploads-' . $route_type . '-generic-policy-allow-parity'
	);
	uploads_media_delivery_assert( 1 === $GLOBALS['uploads_media_delivery_policy_calls'] && array( 'canonical' ) === $GLOBALS['uploads_media_delivery_policy_operations'], 'uploads-' . $route_type . '-generic-policy-enters-the-canonical-evaluator-once' );
}

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_item']->visibility = 'private';
$GLOBALS['uploads_media_delivery_policy_allowed']   = false;
uploads_media_delivery_assert(
	false === $controller->check_download_permissions(
		new Uploads_Media_Delivery_Request(
			array(
				'type' => 'item',
				'id'   => 17,
			),
			array( 'share_token' => 'opaque-upload-share-token' )
		)
	),
	'uploads-item-generic-policy-deny-parity'
);
uploads_media_delivery_assert( 1 === $GLOBALS['uploads_media_delivery_policy_calls'] && array( 'canonical' ) === $GLOBALS['uploads_media_delivery_policy_operations'] && array( 'opaque-upload-share-token' ) === $GLOBALS['uploads_media_delivery_policy_tokens'], 'uploads-item-generic-policy-forwards-opaque-token-once' );
uploads_media_delivery_assert( 0 === $GLOBALS['uploads_media_delivery_drive_instances'], 'uploads-item-policy-denial-does-not-touch-provider-delivery' );

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_item']->status     = 'draft';
$GLOBALS['uploads_media_delivery_item']->visibility = 'private';
$GLOBALS['uploads_media_delivery_policy_allowed']   = false;
uploads_media_delivery_assert(
	false === $controller->check_download_permissions(
		new Uploads_Media_Delivery_Request(
			array(
				'type' => 'item',
				'id'   => 17,
			)
		)
	),
	'uploads-unpublished-item-is-denied-before-generic-policy'
);
uploads_media_delivery_assert( 0 === $GLOBALS['uploads_media_delivery_policy_calls'], 'uploads-unpublished-item-does-not-fall-through-to-policy' );

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_item']->visibility = 'private';
$GLOBALS['uploads_media_delivery_policy_allowed']   = false;
uploads_media_delivery_assert(
	true === $controller->check_download_permissions(
		new Uploads_Media_Delivery_Request(
			array(
				'type' => 'item',
				'id'   => 17,
			),
			array( 'media_cap' => 'valid-capability' )
		)
	),
	'uploads-valid-standalone-capability-bypasses-generic-policy'
);
uploads_media_delivery_assert( 0 === $GLOBALS['uploads_media_delivery_policy_calls'], 'uploads-valid-standalone-capability-has-no-policy-fallback' );

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_item']->visibility = 'private';
$GLOBALS['uploads_media_delivery_policy_allowed']   = false;
uploads_media_delivery_assert(
	false === $controller->check_download_permissions(
		new Uploads_Media_Delivery_Request(
			array(
				'type' => 'item',
				'id'   => 17,
			),
			array( 'media_cap' => 'stale-capability' )
		)
	),
	'uploads-stale-capability-falls-back-to-generic-policy'
);
uploads_media_delivery_assert( 1 === $GLOBALS['uploads_media_delivery_policy_calls'] && array( 'canonical' ) === $GLOBALS['uploads_media_delivery_policy_operations'], 'uploads-stale-capability-falls-back-once' );

$controller_ref = new ReflectionClass( 'Free_Library_REST_Uploads_Controller' );
foreach ( array( 'encrypted_download_stream_read', 'encrypted_download_stream_eof', 'read_encrypted_download_stream' ) as $closed_stream_method ) {
	foreach ( array( false, true ) as $closed_stream_provider ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- An owned in-memory PHP handle is required to reproduce its closed-resource state.
		$closed_stream = fopen( 'php://temp', 'w+b' );
		uploads_media_delivery_assert( is_resource( $closed_stream ), 'closed-stream-fixture-opens-an-owned-memory-stream' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close only this fixture's in-memory handle; WP_Filesystem cannot represent its lifetime.
		fclose( $closed_stream );
		$closed_stream_arguments = 'encrypted_download_stream_eof' === $closed_stream_method
			? array( $closed_stream, $closed_stream_provider )
			: ( 'encrypted_download_stream_read' === $closed_stream_method ? array( $closed_stream, 1, $closed_stream_provider ) : array( $closed_stream, 16, null, $closed_stream_provider ) );
		$closed_stream_result    = $controller_ref->getMethod( $closed_stream_method )->invokeArgs( $controller, $closed_stream_arguments );
		uploads_media_delivery_assert( is_wp_error( $closed_stream_result ) && ( $closed_stream_provider ? 'gdrive_stream_invalid' : 'file_not_readable' ) === $closed_stream_result->get_error_code() && array( 'status' => $closed_stream_provider ? 502 : 500 ) === $closed_stream_result->get_error_data(), 'closed-native-and-provider-streams-return-the-existing-finite-refusal' );
	}
}

foreach (
	array(
		'binary-short-chunks' => array( array( "\0A", "\xffB" ), array( false, false, true ), 4, "\0A\xffB", array( 'eof', 'read:5', 'eof', 'read:3', 'eof' ) ),
		'one-probe-byte'      => array( array( 'abc', 'de' ), array( false, false ), null, array( 'download_buffer_limit', 413 ), array( 'eof', 'read:5', 'eof', 'read:2' ) ),
		'overlong-chunk'      => array( array( 'abcdef' ), array( false ), null, array( 'download_buffer_limit', 413 ), array( 'eof', 'read:5' ) ),
		'partial-read-fault'  => array( array( 'ab', new RuntimeException( 'Synthetic stream read failure.' ) ), array( false, false ), null, array( 'gdrive_stream_invalid', 502 ), array( 'eof', 'read:5', 'eof', 'read:3' ) ),
		'partial-stall'       => array( array( 'ab', '' ), array( false, false, false ), null, array( 'gdrive_stream_invalid', 502 ), array( 'eof', 'read:5', 'eof', 'read:3', 'eof' ) ),
	) as $buffer_case_name => $buffer_case
) {
	$buffer_stream = new class( $buffer_case[0], $buffer_case[1] ) {
		/**
		 * Observed provider operations.
		 *
		 * @var list<string>
		 */
		public $calls = array();
		/**
		 * Queued read outcomes.
		 *
		 * @var list<string|RuntimeException>
		 */
		private $chunks;
		/**
		 * Queued EOF outcomes.
		 *
		 * @var list<bool>
		 */
		private $endings;

		/**
		 * Set exact read/EOF outcomes without touching a provider.
		 *
		 * @param array<int,string|RuntimeException> $chunks Read outcomes.
		 * @param array<int,bool>                    $endings EOF outcomes.
		 */
		public function __construct( array $chunks, array $endings ) {
			$this->chunks  = $chunks;
			$this->endings = $endings;
		}

		/**
		 * Return or throw the next supplied chunk.
		 *
		 * @param int $length Requested byte allowance.
		 * @return string Next chunk.
		 * @throws RuntimeException When an unscripted read occurs.
		 */
		public function read( $length ) {
			$this->calls[] = 'read:' . $length;
			$chunk         = array_shift( $this->chunks );
			if ( $chunk instanceof RuntimeException ) {
				throw $chunk;
			}
			if ( ! is_string( $chunk ) ) {
				throw new RuntimeException( 'Unexpected extra stream read.' );
			}
			return $chunk;
		}

		/**
		 * Return the next supplied EOF result.
		 *
		 * @return bool Next EOF state.
		 * @throws RuntimeException When an unscripted EOF check occurs.
		 */
		public function eof() {
			$this->calls[] = 'eof';
			$ending        = array_shift( $this->endings );
			if ( ! is_bool( $ending ) ) {
				throw new RuntimeException( 'Unexpected extra stream EOF check.' );
			}
			return $ending;
		}
	};
	$buffer_result = $controller_ref->getMethod( 'read_encrypted_download_stream' )->invoke( $controller, $buffer_stream, 4, $buffer_case[2], true );
	if ( is_array( $buffer_case[3] ) ) {
		uploads_media_delivery_assert( is_wp_error( $buffer_result ) && $buffer_case[3][0] === $buffer_result->get_error_code() && $buffer_case[3][1] === $buffer_result->get_error_data()['status'], 'bounded-stream-refusal-' . $buffer_case_name );
	} else {
		uploads_media_delivery_assert( $buffer_case[3] === $buffer_result, 'bounded-stream-content-' . $buffer_case_name );
	}
	uploads_media_delivery_assert( $buffer_case[4] === $buffer_stream->calls, 'bounded-stream-exact-call-order-and-byte-budget-' . $buffer_case_name );
}
$parse_memory_limit = $controller_ref->getMethod( 'parse_memory_limit_bytes' );
uploads_media_delivery_assert( 128 * MB_IN_BYTES === $parse_memory_limit->invoke( null, '128M' ), 'uploads-memory-limit-parser-parses-megabyte-shorthand' );
uploads_media_delivery_assert( 256 * MB_IN_BYTES === $parse_memory_limit->invoke( null, '256M' ), 'uploads-memory-limit-parser-parses-larger-megabyte-shorthand' );
uploads_media_delivery_assert( null === $parse_memory_limit->invoke( null, '-1' ), 'uploads-memory-limit-parser-treats-unlimited-as-unknown' );
uploads_media_delivery_assert( null === $parse_memory_limit->invoke( null, 'not-a-limit' ), 'uploads-memory-limit-parser-rejects-invalid-values' );
$effective_limit = $controller_ref->getMethod( 'effective_buffered_download_limit' );
uploads_media_delivery_assert(
	64 * MB_IN_BYTES === $effective_limit->invoke( null, 128 * MB_IN_BYTES, 256 * MB_IN_BYTES, 32 * MB_IN_BYTES ),
	'uploads-memory-limit-derives-runtime-safe-buffer-budget-from-current-usage'
);
uploads_media_delivery_assert(
	intdiv( 32 * MB_IN_BYTES, 3 ) === $effective_limit->invoke( null, 128 * MB_IN_BYTES, 128 * MB_IN_BYTES, 64 * MB_IN_BYTES ),
	'uploads-memory-limit-derives-a-smaller-buffer-budget-under-low-memory'
);
uploads_media_delivery_assert(
	32 * MB_IN_BYTES === $effective_limit->invoke( null, 128 * MB_IN_BYTES, null, 0 )
		&& 16 * MB_IN_BYTES === $effective_limit->invoke( null, 16 * MB_IN_BYTES, null, 0 ),
	'uploads-memory-limit-uses-a-conservative-absolute-cap-for-unknown-runtime-limits'
);
$buffer_maximum = $controller_ref->getMethod( 'get_max_buffered_download_bytes' );
$memory_setting = ini_get( 'memory_limit' );
// phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed -- The case under test is a process without a limit; restored below.
ini_set( 'memory_limit', '-1' );
$unlimited_maximum = $buffer_maximum->invoke( $controller_ref->newInstanceWithoutConstructor() );
// phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed -- Restores this process's own setting.
ini_set( 'memory_limit', $memory_setting );
uploads_media_delivery_assert( 128 * MB_IN_BYTES === $unlimited_maximum, 'uploads-unlimited-process-gets-the-operator-limit' );

uploads_media_delivery_reset( $root );
$controller                                = $controller_ref->newInstanceWithoutConstructor();
$GLOBALS['uploads_media_delivery_version'] = uploads_media_delivery_version( 'google_drive', true );
$head_response                             = $controller->download_encrypted_file(
	new Uploads_Media_Delivery_Request(
		array(
			'type' => 'version',
			'id'   => 91,
		),
		array(),
		'HEAD'
	)
);
uploads_media_delivery_assert(
	$head_response instanceof WP_Error && 'encrypted_range_unsupported' === $head_response->get_error_code(),
	'uploads-encrypted-drive-head-fails-before-provider-content-reads'
);
uploads_media_delivery_assert(
	0 === $GLOBALS['uploads_media_delivery_drive_detail_calls']
		&& 0 === $GLOBALS['uploads_media_delivery_drive_open_calls']
		&& 0 === $GLOBALS['uploads_media_delivery_drive_content_downloads'],
	'uploads-encrypted-drive-head-does-not-read-provider-metadata-or-body'
);

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_version']             = uploads_media_delivery_version( 'google_drive', true );
$GLOBALS['uploads_media_delivery_drive_declared_size'] = 16;
$GLOBALS['uploads_media_delivery_buffer_limit']        = 15;
$oversize_response                                     = $controller->download_encrypted_file(
	new Uploads_Media_Delivery_Request(
		array(
			'type' => 'version',
			'id'   => 91,
		)
	)
);
uploads_media_delivery_assert(
	$oversize_response instanceof WP_Error && 'download_buffer_limit' === $oversize_response->get_error_code(),
	'uploads-encrypted-drive-known-oversize-fails-before-opening-provider-stream'
);
uploads_media_delivery_assert(
	1 === $GLOBALS['uploads_media_delivery_drive_detail_calls']
		&& 0 === $GLOBALS['uploads_media_delivery_drive_open_calls']
		&& 0 === $GLOBALS['uploads_media_delivery_drive_content_downloads'],
	'uploads-encrypted-drive-known-oversize-reads-only-size-metadata'
);

foreach ( array( 'read', 'eof' ) as $throw_on ) {
	uploads_media_delivery_reset( $root );
	$GLOBALS['uploads_media_delivery_version']        = uploads_media_delivery_version( 'google_drive', true );
	$GLOBALS['uploads_media_delivery_drive_bytes']    = 'enc:drive-bytes';
	$GLOBALS['uploads_media_delivery_drive_throw_on'] = $throw_on;
	$controller                                       = $controller_ref->newInstanceWithoutConstructor();
	ob_start();
	$throw_response = $controller->download_encrypted_file(
		new Uploads_Media_Delivery_Request(
			array(
				'type' => 'version',
				'id'   => 91,
			)
		)
	);
	$throw_output   = ob_get_clean();
	uploads_media_delivery_assert(
		$throw_response instanceof WP_Error
			&& 'gdrive_stream_invalid' === $throw_response->get_error_code()
			&& 502 === (int) ( $throw_response->get_error_data()['status'] ?? 0 ),
		'uploads-encrypted-drive-' . $throw_on . '-throwable-maps-to-generic-provider-error'
	);
	uploads_media_delivery_assert(
		0 === $GLOBALS['uploads_media_delivery_decrypt_calls'] && '' === $throw_output,
		'uploads-encrypted-drive-' . $throw_on . '-throwable-never-decrypts-or-outputs'
	);
}

$drive_content_type = $controller_ref->getMethod( 'get_drive_content_type' );
uploads_media_delivery_assert(
	'application/pdf' === $drive_content_type->invoke( $controller, 'application/pdf', 'application/octet-stream', 'fixture.bin', 'application/octet-stream' ),
	'uploads-recognized-drive-mime-overrides-record-fallback'
);
uploads_media_delivery_assert(
	'application/octet-stream' === $drive_content_type->invoke( $controller, "application/pdf\r\nX-Injected: yes", 'application/octet-stream', 'fixture.bin', 'application/octet-stream' ),
	'uploads-drive-crlf-mime-falls-back-without-header-injection'
);
uploads_media_delivery_assert(
	'application/pdf' === $drive_content_type->invoke( $controller, 'application/x-untrusted-format', 'application/pdf', 'fixture.bin', 'application/octet-stream' ),
	'uploads-unknown-drive-mime-falls-back-to-record-derived-type'
);
uploads_media_delivery_assert(
	'text/vtt; charset=UTF-8' === $drive_content_type->invoke( $controller, 'application/pdf', 'application/pdf', 'fixture.vtt', 'application/octet-stream' ),
	'uploads-vtt-delivery-retains-forced-charset'
);
$mime_normalizer    = $controller_ref->getMethod( 'normalize_download_content_type' );
$version_type       = $controller_ref->getMethod( 'get_version_content_type' );
foreach ( array( 'epub' => 'application/epub+zip', 'azw3' => 'application/vnd.amazon.mobi8-ebook', 'cbz' => 'application/vnd.comicbook+zip', 'fb2' => 'application/octet-stream', 'bin' => 'application/octet-stream' ) as $book_format => $book_type ) {
	$served_type = $mime_normalizer->invoke( $controller, $version_type->invoke( $controller, (object) array( 'file_type' => $book_format ), 'book.' . $book_format ) );
	uploads_media_delivery_assert( $book_type === $served_type, 'uploads-e-book-content-type-' . $book_format );
}
$unsafe_header_type = $mime_normalizer->invoke( $controller, "application/pdf\r\nX-Injected: yes", 'application/pdf' );
uploads_media_delivery_assert(
	false === strpos( $unsafe_header_type, "\r" ) && false === strpos( $unsafe_header_type, "\n" ),
	'uploads-all-content-type-header-paths-reject-control-characters'
);
foreach ( array( 'text/html', 'application/xhtml+xml', 'image/svg+xml', 'application/javascript', 'application/xml', 'application/x-unknown' ) as $unsafe_mime ) {
	uploads_media_delivery_assert(
		'application/octet-stream' === $mime_normalizer->invoke( $controller, $unsafe_mime, 'application/octet-stream' ),
		'uploads-non-executable-mime-policy-rejects-' . str_replace( array( '/', '+' ), array( '-', '-' ), $unsafe_mime )
	);
}
$inert_compatibility_mimes = array(
	'video/quicktime',
	'video/x-msvideo',
	'video/avi',
	'audio/x-wav',
	'application/ogg',
	'audio/x-m4a',
	'application/x-subrip',
	'application/zip',
	'application/x-zip-compressed',
	'text/csv',
);
foreach ( $inert_compatibility_mimes as $inert_mime ) {
	uploads_media_delivery_assert(
		$inert_mime === $mime_normalizer->invoke( $controller, $inert_mime, 'application/octet-stream' ),
		'uploads-inert-local-storage-mime-remains-deliverable-' . str_replace( array( '/', '+' ), array( '-', '-' ), $inert_mime )
	);
}
$declared_product_mimes = array(
	'application/rtf',
	'text/rtf',
	'application/vnd.oasis.opendocument.text',
	'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
	'application/msword',
	'application/vnd.openxmlformats-officedocument.presentationml.presentation',
	'application/vnd.ms-powerpoint',
	'application/cdfv2',
	'application/x-ole-storage',
	'video/x-m4v',
	'video/x-ms-wmv',
	'video/x-matroska',
	'video/3gpp',
	'video/3gpp2',
);
foreach ( $declared_product_mimes as $declared_mime ) {
	uploads_media_delivery_assert(
		$declared_mime === $mime_normalizer->invoke( $controller, $declared_mime, 'application/octet-stream' ),
		'uploads-declared-product-mime-remains-deliverable-' . str_replace( array( '/', '+' ), array( '-', '-' ), $declared_mime )
	);
}

uploads_media_delivery_assert( false !== strpos( $uploads_source, "'methods'             => 'GET, HEAD'" ), 'uploads-download-route-keeps-get-and-head-methods' );
uploads_media_delivery_assert( false !== strpos( $downloads_source, 'wp_safe_redirect( esc_url_raw( $version->source_value ) )' ), 'uploads-url-delivery-uses-wordpress-safe-redirect-policy' );
uploads_media_delivery_assert( false !== strpos( $downloads_source, "header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' )" ), 'uploads-private-delivery-keeps-no-store-headers' );
$binary_suppressions = preg_match_all( '/phpcs:ignore WordPress\.Security\.EscapeOutput\.OutputNotEscaped -- These are byte-exact private download bytes; escaping would corrupt binary content\. The response is guarded by private, no-store, nosniff headers\./', $downloads_source );
uploads_media_delivery_assert( 3 === $binary_suppressions, 'uploads-binary-echoes-have-three-exact-byte-preserving-suppressions' );
uploads_media_delivery_assert( false !== strpos( $downloads_source, "header( 'Content-Type: ' . \$this->normalize_download_content_type( \$content_type ) );" ), 'uploads-content-type-header-uses-central-safe-normalizer' );
$send_headers_source = substr( $downloads_source, strpos( $downloads_source, 'private function send_download_headers' ), strpos( $downloads_source, 'private function send_private_download_headers' ) - strpos( $downloads_source, 'private function send_download_headers' ) );
uploads_media_delivery_assert( false !== strpos( $send_headers_source, 'normalize_download_content_type( $content_type )' ) && false !== strpos( $send_headers_source, "\$this->download_inline ? 'inline' : 'attachment'" ), 'uploads-inline-and-attachment-header-paths-share-content-type-normalizer' );
uploads_media_delivery_assert( false === strpos( $downloads_source, 'get_allowed_mime_types' ), 'uploads-content-type-policy-does-not-inherit-wordpress-upload-permissions' );
$encrypted_drive_source = substr( $downloads_source, strpos( $downloads_source, 'private function stream_encrypted_download_drive' ), strpos( $downloads_source, 'private function read_encrypted_download_path' ) - strpos( $downloads_source, 'private function stream_encrypted_download_drive' ) );
uploads_media_delivery_assert( false !== strpos( $encrypted_drive_source, 'open_file_stream' ) && false === strpos( $encrypted_drive_source, 'download_file_content' ), 'uploads-encrypted-drive-uses-the-bounded-provider-stream-without-full-body-downloads' );

$ordinary_lookup = new ReflectionMethod( $controller, 'get_download_version' );
$version_request = new Uploads_Media_Delivery_Request(
	array(
		'type' => 'version',
		'id'   => 91,
	)
);
$item_request    = new Uploads_Media_Delivery_Request(
	array(
		'type' => 'item',
		'id'   => 17,
	)
);
$read_version    = static function ( $request ) use ( $ordinary_lookup, $controller ) {
	try {
		return $ordinary_lookup->invoke( $controller, $request );
	} catch ( Throwable $throwable ) {
		return $throwable;
	}
};

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_version']->id      = '91';
$GLOBALS['uploads_media_delivery_version']->item_id = '17';
$healthy_item_version                               = $read_version( $item_request );
uploads_media_delivery_assert(
	$healthy_item_version === $GLOBALS['uploads_media_delivery_version'] && 1 === $GLOBALS['uploads_media_delivery_version_row_reads'],
	'download-item-route-resolves-ready-main-version-with-native-numeric-ids'
);

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_version']->id      = '91';
$GLOBALS['uploads_media_delivery_version']->item_id = '17';
$healthy_version                                    = $read_version( $version_request );
uploads_media_delivery_assert(
	$healthy_version === $GLOBALS['uploads_media_delivery_version'] && 1 === $GLOBALS['uploads_media_delivery_version_row_reads'],
	'download-version-route-resolves-ready-row-with-native-numeric-ids'
);

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_readiness_probe'] = 'absent';
unset( $GLOBALS['uploads_media_delivery_version']->readiness_status );
$legacy_version = $read_version( $version_request );
uploads_media_delivery_assert(
	$legacy_version === $GLOBALS['uploads_media_delivery_version'] && 1 === $GLOBALS['uploads_media_delivery_version_row_reads'],
	'download-clean-absent-readiness-column-keeps-legacy-version-read'
);

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_version'] = null;
$missing_version                           = $read_version( $version_request );
uploads_media_delivery_assert(
	is_wp_error( $missing_version ) && 'file_not_found' === $missing_version->get_error_code() && 404 === $missing_version->get_error_data()['status'],
	'download-clean-missing-version-row-remains-file-not-found'
);

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_version']->readiness_status = 'quarantined';
$unready_version = $read_version( $version_request );
uploads_media_delivery_assert(
	is_wp_error( $unready_version ) && 'file_not_found' === $unready_version->get_error_code() && 404 === $unready_version->get_error_data()['status'],
	'download-clean-present-nonready-version-remains-file-not-found'
);

foreach ( array(
	array( 'error', 'version' ),
	array( 'throw', 'item' ),
	array( 'malformed', 'version' ),
) as $probe_case ) {
	uploads_media_delivery_reset( $root );
	$GLOBALS['uploads_media_delivery_readiness_probe'] = $probe_case[0];
	$request      = 'item' === $probe_case[1] ? $item_request : $version_request;
	$failed_probe = $read_version( $request );
	uploads_media_delivery_assert(
		is_wp_error( $failed_probe ) && 'download_unavailable' === $failed_probe->get_error_code() && 503 === $failed_probe->get_error_data()['status'],
		'download-readiness-probe-' . $probe_case[0] . '-is-finite-unavailable-503'
	);
	uploads_media_delivery_assert(
		0 === $GLOBALS['uploads_media_delivery_version_row_reads'],
		'download-readiness-probe-' . $probe_case[0] . '-stops-before-version-row-read'
	);
}

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_policy_allowed']  = true;
$GLOBALS['uploads_media_delivery_readiness_probe'] = 'error';
$permission_on_uncertain_version                   = $controller->check_download_permissions( $version_request );
uploads_media_delivery_assert(
	false === $permission_on_uncertain_version && 0 === $GLOBALS['uploads_media_delivery_policy_calls'],
	'download-permission-remains-boolean-deny-on-uncertain-public-version-read'
);

foreach ( array(
	array( 'fault', 'version' ),
	array( 'throw', 'item' ),
) as $row_failure_case ) {
	uploads_media_delivery_reset( $root );
	$GLOBALS[ 'uploads_media_delivery_query_' . $row_failure_case[0] ] = 'version';
	$request    = 'item' === $row_failure_case[1] ? $item_request : $version_request;
	$failed_row = $read_version( $request );
	uploads_media_delivery_assert(
		is_wp_error( $failed_row ) && 'download_unavailable' === $failed_row->get_error_code() && 503 === $failed_row->get_error_data()['status'],
		'download-version-row-' . $row_failure_case[0] . '-is-finite-unavailable-503'
	);
	uploads_media_delivery_assert(
		1 === $GLOBALS['uploads_media_delivery_version_row_reads'],
		'download-version-row-' . $row_failure_case[0] . '-counts-native-read-attempt'
	);
}

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_version'] = false;
$malformed_version_row                     = $read_version( $version_request );
uploads_media_delivery_assert(
	is_wp_error( $malformed_version_row ) && 'download_unavailable' === $malformed_version_row->get_error_code() && 503 === $malformed_version_row->get_error_data()['status'],
	'download-malformed-version-row-is-finite-unavailable-503'
);
uploads_media_delivery_assert( 1 === $GLOBALS['uploads_media_delivery_version_row_reads'], 'download-malformed-version-row-counts-native-read-attempt' );

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_policy_allowed']        = true;
$GLOBALS['uploads_media_delivery_version']->source_value = 'protected-local://missing';
$local_reference_response                                = ( new Free_Library_REST_Uploads_Controller() )->download_encrypted_file( $version_request );
uploads_media_delivery_assert(
	is_wp_error( $local_reference_response ) && 'file_not_found' === $local_reference_response->get_error_code() && 404 === $local_reference_response->get_error_data()['status'],
	'download-unresolved-local-reference-remains-file-not-found'
);
uploads_media_delivery_assert(
	array( false ) === $GLOBALS['uploads_media_delivery_local_storage_initialization_arguments'],
	'download-local-delivery-resolves-reference-without-storage-initialization'
);

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_version']->id      = '00091';
$GLOBALS['uploads_media_delivery_version']->item_id = '00017';
$anonymous_context                                  = Free_Library_Download_Read_Context::capture();
uploads_media_delivery_assert( $anonymous_context instanceof Free_Library_Download_Read_Context, 'download-read-context-captures-anonymous-zero-origin' );
$leading_zero_version = $anonymous_context->read_version( 91 );
uploads_media_delivery_assert(
	$leading_zero_version === $GLOBALS['uploads_media_delivery_version']
	&& '00091' === $leading_zero_version->id
	&& '00017' === $leading_zero_version->item_id,
	'download-read-context-retains-leading-zero-version-tuple'
);
uploads_media_delivery_reset( $root );

foreach ( array( 0, '0' ) as $detached_item_id ) {
	uploads_media_delivery_reset( $root );
	$GLOBALS['uploads_media_delivery_version']->item_id = $detached_item_id;
	$detached_version                                   = $read_version( $version_request );
	uploads_media_delivery_assert(
		$detached_version === $GLOBALS['uploads_media_delivery_version'] && $detached_item_id === $detached_version->item_id
		&& 1 === $GLOBALS['uploads_media_delivery_version_row_reads'],
		'download-exact-version-selection-retains-native-detached-copy-without-mutating-row'
	);
	$detached_context = Free_Library_Download_Read_Context::capture();
	uploads_media_delivery_assert( $detached_context instanceof Free_Library_Download_Read_Context, 'download-detached-context-captures-original-origin' );
	$detached_identity = $detached_context->read_version_identity( 91 );
	uploads_media_delivery_assert(
		is_wp_error( $detached_identity ) && 'download_unavailable' === $detached_identity->get_error_code(),
		'download-ordinary-permission-identity-still-requires-positive-item'
	);
	$detached_by_item = $read_version( $item_request );
	uploads_media_delivery_assert(
		is_wp_error( $detached_by_item ) && 'download_unavailable' === $detached_by_item->get_error_code(),
		'download-item-selection-does-not-admit-detached-copy'
	);
	$GLOBALS['uploads_media_delivery_policy_allowed'] = true;
	uploads_media_delivery_assert(
		false === $controller->check_download_permissions( $version_request ),
		'download-detached-metadata-cannot-grant-ordinary-permission'
	);
}
foreach ( array( null, false, 0.0, -1, '00', '0x0' ) as $invalid_detached_item_id ) {
	uploads_media_delivery_reset( $root );
	$GLOBALS['uploads_media_delivery_version']->item_id = $invalid_detached_item_id;
	$invalid_detached_version                           = $read_version( $version_request );
	uploads_media_delivery_assert(
		is_wp_error( $invalid_detached_version ) && 'download_unavailable' === $invalid_detached_version->get_error_code()
		&& 503 === $invalid_detached_version->get_error_data()['status'],
		'download-detached-selection-rejects-malformed-zero-or-negative-item-identity'
	);
}
uploads_media_delivery_reset( $root );

$actor_drift_context = Free_Library_Download_Read_Context::capture();
uploads_media_delivery_assert( $actor_drift_context instanceof Free_Library_Download_Read_Context, 'download-read-context-captures-before-actor-drift' );
$GLOBALS['uploads_media_delivery_current_user'] = 41;
$actor_drift_result                             = $actor_drift_context->read_version( 91 );
uploads_media_delivery_assert(
	is_wp_error( $actor_drift_result ) && 'download_unavailable' === $actor_drift_result->get_error_code() && 503 === $actor_drift_result->get_error_data()['status'],
	'download-read-context-refuses-actor-drift-with-503'
);
uploads_media_delivery_assert(
	0 === $GLOBALS['uploads_media_delivery_readiness_probe_reads'] && 0 === $GLOBALS['uploads_media_delivery_version_row_reads'],
	'download-read-context-actor-drift-stops-before-probe-and-version-row'
);
uploads_media_delivery_reset( $root );

$database_drift_context = Free_Library_Download_Read_Context::capture();
uploads_media_delivery_assert( $database_drift_context instanceof Free_Library_Download_Read_Context, 'download-read-context-captures-before-database-drift' );
$user_reads_at_capture            = $GLOBALS['uploads_media_delivery_current_user_reads'];
$replacement_database             = new Uploads_Media_Delivery_WPDB();
$replacement_database->last_error = 'replacement-diagnostic';
uploads_media_delivery_reset( $root, $replacement_database );
$database_drift_result = $database_drift_context->read_version( 91 );
uploads_media_delivery_assert(
	is_wp_error( $database_drift_result ) && 'download_unavailable' === $database_drift_result->get_error_code() && 503 === $database_drift_result->get_error_data()['status'],
	'download-read-context-refuses-database-drift-with-503'
);
uploads_media_delivery_assert(
	0 === $GLOBALS['uploads_media_delivery_readiness_probe_reads']
	&& 0 === $GLOBALS['uploads_media_delivery_version_row_reads']
	&& $user_reads_at_capture === $GLOBALS['uploads_media_delivery_current_user_reads']
	&& 'replacement-diagnostic' === $replacement_database->last_error,
	'download-read-context-database-drift-precedes-user-callback-and-preserves-replacement-diagnostic'
);
uploads_media_delivery_reset( $root );

$probe_actor_context = Free_Library_Download_Read_Context::capture();
uploads_media_delivery_assert( $probe_actor_context instanceof Free_Library_Download_Read_Context, 'download-read-context-captures-before-probe-actor-change' );
$GLOBALS['uploads_media_delivery_probe_observer'] = static function () {
	$GLOBALS['uploads_media_delivery_current_user'] = 41;
};
$probe_actor_result                               = $probe_actor_context->read_version( 91 );
uploads_media_delivery_assert(
	is_wp_error( $probe_actor_result ) && 'download_unavailable' === $probe_actor_result->get_error_code() && 503 === $probe_actor_result->get_error_data()['status'],
	'download-read-context-probe-actor-change-refuses-with-503'
);
uploads_media_delivery_assert(
	1 === $GLOBALS['uploads_media_delivery_readiness_probe_reads'] && 0 === $GLOBALS['uploads_media_delivery_version_row_reads'],
	'download-read-context-probe-actor-change-stops-before-version-row'
);
uploads_media_delivery_reset( $root );

$probe_database_context = Free_Library_Download_Read_Context::capture();
uploads_media_delivery_assert( $probe_database_context instanceof Free_Library_Download_Read_Context, 'download-read-context-captures-before-probe-database-change' );
$captured_database                                = $GLOBALS['wpdb'];
$captured_database->last_error                    = 'captured-origin-diagnostic';
$probe_replacement_database                       = null;
$GLOBALS['uploads_media_delivery_probe_observer'] = static function () use ( $root, &$probe_replacement_database ) {
	$probe_replacement_database             = new Uploads_Media_Delivery_WPDB();
	$probe_replacement_database->last_error = 'replacement-diagnostic';
	uploads_media_delivery_reset( $root, $probe_replacement_database );
};
$probe_database_result                            = $probe_database_context->read_version( 91 );
uploads_media_delivery_assert(
	is_wp_error( $probe_database_result ) && 'download_unavailable' === $probe_database_result->get_error_code() && 503 === $probe_database_result->get_error_data()['status'],
	'download-read-context-probe-database-change-refuses-with-503'
);
uploads_media_delivery_assert(
	1 === $GLOBALS['uploads_media_delivery_readiness_probe_reads']
	&& 0 === $GLOBALS['uploads_media_delivery_version_row_reads']
	&& '' === $captured_database->last_error
	&& 'replacement-diagnostic' === $probe_replacement_database->last_error,
	'download-read-context-probe-completes-on-captured-database-and-preserves-replacement-diagnostic'
);
uploads_media_delivery_reset( $root );

$original_permission_version                  = $GLOBALS['uploads_media_delivery_version'];
$original_permission_version->id              = '00091';
$original_permission_version->item_id         = '00017';
$original_permission_version->source_metadata = 'permission-projection-canary';
$permission_identity_context                  = Free_Library_Download_Read_Context::capture();
uploads_media_delivery_assert( $permission_identity_context instanceof Free_Library_Download_Read_Context, 'download-read-context-captures-before-permission-identity-read' );
$permission_identity = $permission_identity_context->read_version_identity( 91 );
uploads_media_delivery_assert(
	$permission_identity instanceof stdClass
	&& array_keys( get_object_vars( $permission_identity ) ) === array( 'id', 'item_id', 'readiness_status' )
	&& '00091' === $permission_identity->id
	&& '00017' === $permission_identity->item_id
	&& 'ready' === $permission_identity->readiness_status
	&& ! property_exists( $permission_identity, 'source_metadata' ),
	'download-permission-identity-read-projects-only-native-ready-tuple'
);
uploads_media_delivery_assert(
	'permission-projection-canary' === $original_permission_version->source_metadata,
	'download-permission-identity-projection-does-not-mutate-native-row'
);
$full_permission_version = $permission_identity_context->read_version( 91 );
uploads_media_delivery_assert(
	$full_permission_version === $original_permission_version
	&& 'permission-projection-canary' === $full_permission_version->source_metadata,
	'download-full-version-read-retains-original-row-and-opaque-metadata'
);
uploads_media_delivery_reset( $root );

unset( $GLOBALS['uploads_media_delivery_version']->readiness_status );
$GLOBALS['uploads_media_delivery_readiness_probe'] = 'absent';
$legacy_identity_context                           = Free_Library_Download_Read_Context::capture();
uploads_media_delivery_assert( $legacy_identity_context instanceof Free_Library_Download_Read_Context, 'download-read-context-captures-before-legacy-identity-read' );
$legacy_permission_identity = $legacy_identity_context->read_version_identity( 91 );
uploads_media_delivery_assert(
	$legacy_permission_identity instanceof stdClass
	&& array_keys( get_object_vars( $legacy_permission_identity ) ) === array( 'id', 'item_id' )
	&& 91 === $legacy_permission_identity->id
	&& 17 === $legacy_permission_identity->item_id
	&& ! property_exists( $legacy_permission_identity, 'readiness_status' ),
	'download-legacy-permission-identity-read-omits-absent-readiness-column'
);
uploads_media_delivery_reset( $root );

// A fresh address for a download link whose capability ran out: signed-in readers only, by the download's own decision.
if ( ! class_exists( 'WP_REST_Response' ) ) {
	final class WP_REST_Response {
		private $data;
		private $status;
		public $headers = array();
		public function __construct( $data = null, $status = 200 ) {
			$this->data   = $data;
			$this->status = $status;
		}
		public function get_data() {
			return $this->data;
		}
		public function get_status() {
			return $this->status;
		}
		public function header( $key, $value ) {
			$this->headers[ $key ] = $value;
		}
	}
}
if ( ! function_exists( 'rest_url' ) ) {
	function rest_url( $path = '' ) {
		return 'https://library.invalid/wp-json/' . ltrim( (string) $path, '/' );
	}
}
if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( $args, $url ) {
		return $url . '?' . http_build_query( $args );
	}
}
$link_controller = new Free_Library_REST_Uploads_Controller();
$link_request    = new Uploads_Media_Delivery_Request(
	array(
		'type' => 'version',
		'id'   => 91,
	),
	array( 'share_token' => 'fixture-share-token' )
);

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_policy_allowed'] = true;
$GLOBALS['uploads_media_delivery_logged_in']      = false;
uploads_media_delivery_assert( false === $link_controller->check_download_link_permissions( $link_request ) && 0 === $GLOBALS['uploads_media_delivery_policy_calls'], 'download-link-refuses-a-visitor-before-policy' );

$GLOBALS['uploads_media_delivery_logged_in'] = true;
uploads_media_delivery_assert( true === $link_controller->check_download_link_permissions( $link_request ) && 1 === $GLOBALS['uploads_media_delivery_policy_calls'], 'download-link-allows-a-signed-in-reader-the-download-policy-allows' );
$link_response = $link_controller->get_download_link( $link_request );
$link_data     = $link_response instanceof WP_REST_Response ? $link_response->get_data() : null;
$link_url      = is_array( $link_data ) && is_string( $link_data['url'] ?? null ) ? $link_data['url'] : '';
$link_query    = array();
parse_str( (string) parse_url( $link_url, PHP_URL_QUERY ), $link_query );
uploads_media_delivery_assert(
	str_ends_with( (string) parse_url( $link_url, PHP_URL_PATH ), '/free-library/v1/downloads/version/91' )
		&& array( 'inline' => '1', 'media_cap' => 'issued-version-91' ) === $link_query
		&& 'private, no-store' === ( $link_response->headers['Cache-Control'] ?? null ),
	'download-link-returns-the-same-download-with-a-new-capability-uncached: ' . $link_url
);
uploads_media_delivery_assert( 0 === $GLOBALS['uploads_media_delivery_drive_instances'], 'download-link-touches-no-provider' );
uploads_media_delivery_assert( array( 'fixture-share-token' ) === array_slice( $GLOBALS['uploads_media_delivery_issued_share_tokens'] ?? array(), -1 ), 'download-link-capability-binds-the-presented-share-token' );

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_logged_in']      = true;
$GLOBALS['uploads_media_delivery_policy_allowed'] = false;
$GLOBALS['uploads_media_delivery_item']->visibility = 'private';
uploads_media_delivery_assert( false === $link_controller->check_download_link_permissions( $link_request ), 'download-link-refuses-a-reader-the-download-policy-refuses' );

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_policy_allowed'] = true;
foreach (
	array(
		'a-capability'    => array( 'media_cap' => 'valid-capability' ),
		'an-lms-course'   => array( 'lms_course_id' => 71 ),
	) as $label => $params
) {
	uploads_media_delivery_assert(
		false === $link_controller->check_download_link_permissions( new Uploads_Media_Delivery_Request( array( 'type' => 'version', 'id' => 91 ), $params ) ),
		'download-link-refuses-a-request-carrying-' . $label
	);
}
$GLOBALS['uploads_media_delivery_logged_in'] = false;
uploads_media_delivery_reset( $root );

// A link, a video or a caption track opened in the browser carries the member's session cookie
// but no REST nonce, so WordPress runs it as user 0. A read-only download then decides for the
// member that cookie names, so a link that outlived its capability still works for them.
$session_request = static function ( array $params = array(), string $method = 'GET', string $type = 'version', int $id = 91 ) {
	return new Uploads_Media_Delivery_Request(
		array(
			'type' => $type,
			'id'   => $id,
		),
		$params,
		$method
	);
};

uploads_media_delivery_reset( $root );
uploads_media_delivery_assert( false === $controller->check_download_permissions( $session_request( array( 'media_cap' => 'stale-capability' ) ) ), 'session-download-refuses-a-visitor-a-members-only-file' );
uploads_media_delivery_assert( array( array( '', 'logged_in' ) ) === $GLOBALS['uploads_media_delivery_cookie_reads'], 'session-download-reads-only-the-logged-in-cookie-once' );
uploads_media_delivery_assert( array() === $GLOBALS['uploads_media_delivery_userdata_reads'], 'session-download-decides-for-nobody-without-a-session' );

foreach (
	array(
		'stale-capability-get' => array( array( 'media_cap' => 'stale-capability' ), 'GET' ),
		'no-capability-get'    => array( array(), 'GET' ),
		'stale-capability-head' => array( array( 'media_cap' => 'stale-capability' ), 'HEAD' ),
	) as $label => $case
) {
	uploads_media_delivery_reset( $root );
	$GLOBALS['uploads_media_delivery_cookie_user'] = 42;
	uploads_media_delivery_assert( true === $controller->check_download_permissions( $session_request( $case[0], $case[1] ) ), 'session-download-allows-the-signed-in-member-' . $label );
	uploads_media_delivery_assert( in_array( 42, $GLOBALS['uploads_media_delivery_userdata_reads'], true ) && 0 === $GLOBALS['uploads_media_delivery_policy_calls'], 'session-download-decides-for-that-member-not-the-ambient-user-' . $label );
	uploads_media_delivery_assert( 0 === $GLOBALS['uploads_media_delivery_drive_instances'], 'session-download-permission-touches-no-provider-' . $label );
}

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_cookie_user'] = 42;
uploads_media_delivery_assert( false === $controller->check_download_permissions( $session_request( array(), 'POST' ) ), 'session-download-ignores-the-cookie-for-a-post' );
uploads_media_delivery_assert( array() === $GLOBALS['uploads_media_delivery_cookie_reads'], 'session-download-post-never-reads-the-cookie' );

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_cookie_user']  = 42;
$GLOBALS['uploads_media_delivery_current_user'] = 9;
$GLOBALS['uploads_media_delivery_logged_in']    = true;
uploads_media_delivery_assert( true === $controller->check_download_permissions( $session_request() ), 'session-download-keeps-the-authenticated-user-of-a-nonce-request' );
uploads_media_delivery_assert( array() === $GLOBALS['uploads_media_delivery_cookie_reads'] && array() === $GLOBALS['uploads_media_delivery_userdata_reads'], 'session-download-authenticated-request-never-reads-the-cookie' );
$GLOBALS['uploads_media_delivery_logged_in'] = false;

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_cookie_user']   = 42;
$GLOBALS['uploads_media_delivery_oauth_context'] = (object) array( 'actor' => 42 );
uploads_media_delivery_assert( false === $controller->check_download_permissions( $session_request() ), 'session-download-leaves-an-agent-request-to-its-delegation' );
uploads_media_delivery_assert( array() === $GLOBALS['uploads_media_delivery_cookie_reads'], 'session-download-agent-request-never-reads-the-cookie' );

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_cookie_user']      = 42;
$GLOBALS['uploads_media_delivery_unapproved_users'] = array( 42 );
uploads_media_delivery_assert( false === $controller->check_download_permissions( $session_request() ), 'session-download-refuses-an-unapproved-account' );

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_cookie_user'] = 77;
uploads_media_delivery_assert( false === $controller->check_download_permissions( $session_request() ) && array( 77 ) === array_unique( $GLOBALS['uploads_media_delivery_userdata_reads'] ), 'session-download-refuses-a-session-whose-account-is-gone' );

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_item']->visibility = 'private';
$GLOBALS['uploads_media_delivery_item']->author_id  = 42;
$GLOBALS['uploads_media_delivery_cookie_user']      = 42;
uploads_media_delivery_assert( true === $controller->check_download_permissions( $session_request( array(), 'GET', 'item', 17 ) ), 'session-download-identifies-the-owner-of-a-private-item' );

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_item']->status = 'draft';
$GLOBALS['uploads_media_delivery_cookie_user']  = 42;
uploads_media_delivery_assert( false === $controller->check_download_permissions( $session_request( array(), 'GET', 'item', 17 ) ), 'session-download-still-refuses-an-unpublished-item' );
uploads_media_delivery_assert( array( 42 ) === $GLOBALS['uploads_media_delivery_userdata_reads'] && 0 === $GLOBALS['uploads_media_delivery_policy_calls'], 'session-download-unpublished-item-is-refused-by-the-publication-gate-before-download-policy' );

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_item']->projection_kind = 'owned';
$GLOBALS['uploads_media_delivery_version']->item_id      = 17;
$GLOBALS['uploads_media_delivery_cookie_user']           = 9;
uploads_media_delivery_assert( false === $controller->check_download_permissions( $session_request( array( 'media_cap' => 'valid-capability' ) ) ), 'session-download-course-file-follows-the-course-decision' );
uploads_media_delivery_assert( array( array( 71, 'content', 9 ) ) === $GLOBALS['uploads_media_delivery_gateway_calls'], 'session-download-course-file-is-decided-for-the-session-member' );
uploads_media_delivery_assert( array() === $GLOBALS['uploads_media_delivery_navigation_calls'], 'session-download-course-file-needs-no-published-media-proof-like-a-nonce-request' );

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_item']->projection_kind = 'owned';
$GLOBALS['uploads_media_delivery_version']->item_id      = 17;
uploads_media_delivery_assert( false === $controller->check_download_permissions( $session_request( array( 'media_cap' => 'valid-capability' ) ) ) && array() === $GLOBALS['uploads_media_delivery_navigation_calls'], 'session-download-course-file-without-a-session-keeps-the-ambient-path' );

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_item']->projection_kind = 'owned';
$GLOBALS['uploads_media_delivery_version']->item_id      = 17;
$GLOBALS['uploads_media_delivery_cookie_user']           = 9;
$GLOBALS['uploads_media_delivery_course_members']        = array( 9 );
uploads_media_delivery_assert( true === $controller->check_download_permissions( $session_request() ), 'session-download-course-file-opens-for-a-course-member-without-a-capability' );
uploads_media_delivery_assert( array( array( 71, 'content', 9 ) ) === $GLOBALS['uploads_media_delivery_gateway_calls'], 'session-download-course-file-asks-the-course-about-the-session-member' );

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_item']->projection_kind = 'owned';
$GLOBALS['uploads_media_delivery_version']->item_id      = 17;
$GLOBALS['uploads_media_delivery_cookie_user']           = 42;
$GLOBALS['uploads_media_delivery_course_members']        = array( 9 );
uploads_media_delivery_assert( false === $controller->check_download_permissions( $session_request() ), 'session-download-course-file-refuses-a-member-outside-the-course' );
uploads_media_delivery_assert( array( array( 71, 'content', 42 ) ) === $GLOBALS['uploads_media_delivery_gateway_calls'], 'session-download-course-file-refusal-is-the-courses-own-answer' );

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_item']->visibility = 'private';
$GLOBALS['uploads_media_delivery_item']->author_id  = 42;
$GLOBALS['uploads_media_delivery_cookie_user']      = 9;
uploads_media_delivery_assert( false === $controller->check_download_permissions( $session_request( array(), 'GET', 'item', 17 ) ), 'session-download-refuses-a-member-another-members-private-item' );

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_item']->visibility = 'private';
$GLOBALS['uploads_media_delivery_item']->author_id  = 42;
$GLOBALS['uploads_media_delivery_cookie_user']      = 9;
$GLOBALS['uploads_media_delivery_user_caps']        = array( 9 => array( 'edit_others_posts' ) );
uploads_media_delivery_assert( true === $controller->check_download_permissions( $session_request( array(), 'GET', 'item', 17 ) ), 'session-download-lets-a-library-editor-open-a-private-item' );

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_item']->status    = 'draft';
$GLOBALS['uploads_media_delivery_item']->author_id = 42;
$GLOBALS['uploads_media_delivery_cookie_user']     = 42;
$GLOBALS['uploads_media_delivery_item_editors']    = array( 42 );
uploads_media_delivery_assert( true === $controller->check_download_permissions( $session_request( array(), 'GET', 'item', 17 ) ), 'session-download-lets-the-editor-of-a-draft-open-it' );

uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_cookie_user']   = 42;
$GLOBALS['uploads_media_delivery_oauth_context'] = 'unreadable';
uploads_media_delivery_assert( false === $controller->check_download_permissions( $session_request() ) && array() === $GLOBALS['uploads_media_delivery_cookie_reads'], 'session-download-an-unreadable-agent-context-falls-back-to-anonymous' );
uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_cookie_user']        = 42;
$GLOBALS['uploads_media_delivery_oauth_context']      = 'unreadable';
$GLOBALS['uploads_media_delivery_item']->access_level = 'public';
uploads_media_delivery_assert( true === $controller->check_download_permissions( $session_request() ) && array() === $GLOBALS['uploads_media_delivery_cookie_reads'], 'session-download-an-unreadable-agent-context-still-serves-a-public-file' );

// An agent's delegated capability for a course-owned file still needs the file as published in the
// course; the session cookie is never consulted for it.
uploads_media_delivery_reset( $root );
$GLOBALS['uploads_media_delivery_item']->projection_kind = 'owned';
$GLOBALS['uploads_media_delivery_version']->item_id      = 17;
$GLOBALS['uploads_media_delivery_course_members']        = array( 42 );
$GLOBALS['uploads_media_delivery_navigation_members']    = array();
$GLOBALS['uploads_media_delivery_cookie_user']           = 9;
uploads_media_delivery_assert( false === $controller->check_download_permissions( $session_request( array( 'media_cap' => 'agent-capability' ) ) ), 'agent-download-course-file-needs-it-published-in-the-course' );
uploads_media_delivery_assert( array( array( 91, 0, 42 ) ) === $GLOBALS['uploads_media_delivery_navigation_calls'] && array() === $GLOBALS['uploads_media_delivery_cookie_reads'], 'agent-download-course-file-is-checked-for-the-delegating-member-only' );
$GLOBALS['uploads_media_delivery_navigation_members'] = array( 42 );
$GLOBALS['uploads_media_delivery_navigation_calls']   = array();
uploads_media_delivery_assert( true === $controller->check_download_permissions( $session_request( array( 'media_cap' => 'agent-capability' ) ) ), 'agent-download-course-file-opens-when-published-and-allowed' );

// Fetch metadata: the session counts for the site's own pages and for a link followed from
// anywhere, never for another site's script or embed (which could read a refusal).
foreach (
	array(
		'cross-site-fetch'     => array( array( 'sec-fetch-site' => 'cross-site', 'sec-fetch-mode' => 'cors' ), false ),
		'cross-site-embed'     => array( array( 'sec-fetch-site' => 'cross-site', 'sec-fetch-mode' => 'no-cors' ), false ),
		'same-site-embed'      => array( array( 'sec-fetch-site' => 'same-site', 'sec-fetch-mode' => 'no-cors' ), false ),
		'same-origin-video'    => array( array( 'sec-fetch-site' => 'same-origin', 'sec-fetch-mode' => 'no-cors' ), true ),
		'typed-address'        => array( array( 'sec-fetch-site' => 'none', 'sec-fetch-mode' => 'navigate' ), true ),
		'link-from-elsewhere'  => array( array( 'sec-fetch-site' => 'cross-site', 'sec-fetch-mode' => 'navigate', 'sec-fetch-dest' => 'document' ), true ),
		'frame-elsewhere'      => array( array( 'sec-fetch-site' => 'cross-site', 'sec-fetch-mode' => 'navigate', 'sec-fetch-dest' => 'iframe' ), false ),
		'frame-same-site'      => array( array( 'sec-fetch-site' => 'same-site', 'sec-fetch-mode' => 'navigate', 'sec-fetch-dest' => 'iframe' ), false ),
		'no-metadata'          => array( array(), true ),
	) as $label => $case
) {
	uploads_media_delivery_reset( $root );
	$GLOBALS['uploads_media_delivery_cookie_user'] = 42;
	$headers = array();
	foreach ( $case[0] as $name => $value ) {
		$headers[ str_replace( '-', '_', $name ) ] = $value;
	}
	$request = new Uploads_Media_Delivery_Request( array( 'type' => 'version', 'id' => 91 ), array(), 'GET', $headers );
	uploads_media_delivery_assert( $case[1] === $controller->check_download_permissions( $request ), 'session-download-fetch-metadata-' . $label );
	uploads_media_delivery_assert( ( $case[1] ? 1 : 0 ) === count( $GLOBALS['uploads_media_delivery_cookie_reads'] ), 'session-download-fetch-metadata-' . $label . '-cookie-read-only-when-honoured' );
}
uploads_media_delivery_reset( $root );

// A file that stays in its source.
$linked_bytes = "%PDF-1.7 accepted content\n";
foreach (
	array(
		'whole'         => array( 'GET', '', $linked_bytes . '|status:200' ),
		'range'         => array( 'GET', 'bytes=5-7', '1.7|status:206' ),
		'unsatisfiable' => array( 'GET', 'bytes=500-', '|status:416' ),
		'head'          => array( 'HEAD', '', '|status:200' ),
	) as $label => list( $method, $range, $expected )
) {
	uploads_media_delivery_assert( $expected === uploads_media_delivery_run_child( array( '--delivery', $root, 'linked', '0', $method, $range ) ), 'download-linked-' . $label );
}
uploads_media_delivery_assert( '|status:200' === uploads_media_delivery_run_child( array( '--delivery', $root, 'linked-empty', '0', 'GET', '' ) ), 'download-linked-empty-file' );
uploads_media_delivery_assert( '|status:416' === uploads_media_delivery_run_child( array( '--delivery', $root, 'linked-empty', '0', 'GET', 'bytes=0-0' ) ), 'download-linked-empty-file-has-no-range' );
$linked_request = new Uploads_Media_Delivery_Request( array( 'type' => 'version', 'id' => 91 ) );
foreach ( array( 'changed' => array( 'library_file_changed', 409 ), 'missing' => array( 'library_file_missing', 404 ), 'unavailable' => array( 'library_file_unavailable', 503 ) ) as $state => list( $code, $status ) ) {
	uploads_media_delivery_reset( $root );
	list( $linked_controller ) = uploads_media_delivery_linked( $state );
	$refused                   = $linked_controller->download_encrypted_file( $linked_request );
	uploads_media_delivery_assert( is_wp_error( $refused ) && $code === $refused->get_error_code() && $status === $refused->get_error_data()['status'], 'download-linked-refuses-' . $state );
}
uploads_media_delivery_reset( $root );
list( $linked_controller ) = uploads_media_delivery_linked();
$linked_refusing           = new Linked_Refusing_File();
( new ReflectionProperty( Free_Library_REST_Downloads_Controller::class, 'linked_files' ) )->setValue( $linked_controller, $linked_refusing );
$_SERVER['HTTP_RANGE']     = 'bytes=2-5';
$linked_refused            = $linked_controller->download_encrypted_file( $linked_request );
unset( $_SERVER['HTTP_RANGE'] );
uploads_media_delivery_assert( is_wp_error( $linked_refused ) && 'library_file_unavailable' === $linked_refused->get_error_code(), 'download-linked-refuses-before-the-headers' );
uploads_media_delivery_assert( array( 2, 4 ) === $linked_refusing->asked && $linked_refusing->closed, 'download-linked-asks-for-the-range-and-lets-go' );

list( $linked_controller, $linked_fixture ) = uploads_media_delivery_linked();
$GLOBALS['uploads_media_delivery_item']->visibility = 'private';
uploads_media_delivery_assert( true !== $linked_controller->check_download_permissions( $linked_request ) && 0 === $linked_fixture->link_reads, 'download-linked-access-is-checked-before-the-file' );

echo 'Uploads/Media delivery regression tests passed (' . (int) $GLOBALS['uploads_media_delivery_assertions'] . " assertions).\n";

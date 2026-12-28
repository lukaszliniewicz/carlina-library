<?php

declare(strict_types=1);

/**
 * Focused lifecycle contract for cover promotion and public conditional delivery.
 */
define( 'ABSPATH', __DIR__ . '/' );
$cover_cwebp_case = in_array( $argv[1] ?? '', array( '--cwebp', '--cwebp-unavailable', '--cwebp-native' ), true ) ? $argv[1] : '';
define( 'FREE_LIBRARY_MEDIA_CONVERTER', '' === $cover_cwebp_case ? 'wp' : 'auto' );
if ( '' !== $cover_cwebp_case ) {
	define( 'FREE_LIBRARY_MEDIA_CWEBP_BIN', '--cwebp-native' === $cover_cwebp_case ? '/usr/bin/cwebp' : '/synthetic/cwebp ; $(literal) tool' );
	if ( '--cwebp-native' !== $cover_cwebp_case ) {
		require_once __DIR__ . '/fixtures/media/class-free-library-bounded-native-command.php';
	}
}

require_once __DIR__ . '/fixtures/media/class-cover-media-signed-size-stream.php';

$cover_media_root = sys_get_temp_dir() . '/free-library-cover-media-' . bin2hex( random_bytes( 8 ) );
if ( ! mkdir( $cover_media_root, 0700, true ) ) {
	throw new RuntimeException( 'Could not create the cover media fixture root.' );
}

function cover_media_assert( bool $condition, string $message ): void {
	if ( $condition ) {
		return;
	}

	fwrite( STDERR, "Cover media lifecycle regression failed: {$message}\n" );
	exit( 1 );
}

function cover_media_remove_tree( string $path ): void {
	if ( ! is_dir( $path ) ) {
		return;
	}

	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $iterator as $entry ) {
		$entry->isDir() ? rmdir( $entry->getPathname() ) : unlink( $entry->getPathname() );
	}
	rmdir( $path );
}

register_shutdown_function(
	static function () use ( $cover_media_root ): void {
		cover_media_remove_tree( $cover_media_root );
	}
);

class WP_Error {
	private string $code;
	private string $message;
	private $data;

	public function __construct( string $code, string $message = '', $data = null ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_code(): string {
		return $this->code; }
	public function get_error_message(): string {
		return $this->message; }
	public function get_error_data() {
		return $this->data; }
}

function is_wp_error( $value ): bool {
	return $value instanceof WP_Error; }
function __( string $text, ?string $domain = null ): string {
	unset( $domain );
	return $text; }
function apply_filters( string $hook, $value, ...$args ) {
	if ( 'free_library_media_config_value' === $hook && 'FREE_LIBRARY_MEDIA_CONVERTER' === ( $args[0] ?? '' ) && isset( $GLOBALS['cover_media_cwebp_mode'] ) ) {
		return $GLOBALS['cover_media_cwebp_mode'];
	}
	return $value;
}
function wp_json_encode( $value ): string {
	return (string) json_encode( $value, JSON_UNESCAPED_SLASHES ); }
function wp_normalize_path( string $path ): string {
	return str_replace( '\\', '/', $path ); }
function trailingslashit( string $path ): string {
	return rtrim( $path, '/\\' ) . '/'; }
function wp_upload_dir( $time = null, bool $refresh = true ): array {
	unset( $time, $refresh );
	return array( 'basedir' => $GLOBALS['cover_media_root'] . '/uploads' ); }
function wp_mkdir_p( string $path ): bool {
	return is_dir( $path ) || mkdir( $path, 0777, true ); }
function wp_generate_password( int $length = 12, bool $special = true, bool $extra = false ): string {
	unset( $length, $special, $extra );
	static $id = 0;
	return 'tmp' . ++$id; }
function current_time( string $type ): string {
	unset( $type );
	return '2026-09-13 10:00:00'; }
function status_header( int $status ): void {
	$GLOBALS['cover_media_status'] = $status; }

class Free_Library_Media_Storage_Migration {}

class Free_Library_Local_Storage {
	public static function is_protected_reference( $reference ): bool {
		unset( $reference );
		return false; }
	public function get_writable_path( string $reference ): string {
		return $GLOBALS['cover_media_root'] . '/uploads/' . ltrim( $reference, '/' ); }
	public function get_readable_path( string $reference ): string {
		return $this->get_writable_path( $reference ); }
	public function get_path( string $reference ): string {
		unset( $reference );
		return (string) ( $GLOBALS['cover_media_endpoint_path'] ?? '' ); }
}

class Cover_Media_Test_Image_Editor {
	private string $source;

	public function __construct( string $source ) {
		$this->source = $source; }

	/**
	 * Accepts image quality while keeping this fixture deterministic.
	 *
	 * @param int|null $quality Requested quality, ignored by this fixture.
	 * @param array    $dims    Requested dimensions, ignored by this fixture.
	 * @return bool True because the fixture accepts every quality.
	 */
	public function set_quality( $quality = null, $dims = array() ): bool {
		unset( $quality, $dims );
		return true;
	}

	public function get_size(): array {
		return array(
			'width'  => 1,
			'height' => 1,
		); }
	public function resize( int $width, $height, bool $crop ): bool {
		unset( $width, $height, $crop );
		return true; }

	/**
	 * Copies the source to the requested path and returns WordPress save metadata.
	 *
	 * @param string $path Destination path for the generated image.
	 * @param string $mime Requested output MIME type.
	 * @return array<string, int|string>|WP_Error Saved image metadata or a copy/size error.
	 */
	public function save( string $path, string $mime ): array|WP_Error {
		if ( ! copy( $this->source, $path ) ) {
			return new WP_Error( 'editor_save_failed', 'save failed' );
		}

		$filesize = filesize( $path );
		if ( false === $filesize ) {
			return new WP_Error( 'editor_save_metadata_failed', 'Could not read saved image size.' );
		}

		$reported_path = $path;
		if ( ! empty( $GLOBALS['cover_media_return_invalid_saved_path'] ) ) {
			$reported_path .= '.missing';
		}

		return array(
			'path'      => $reported_path,
			'file'      => basename( $reported_path ),
			'width'     => 1,
			'height'    => 1,
			'mime-type' => $mime,
			'filesize'  => $filesize,
		);
	}
}

function wp_get_image_editor( string $source ): Cover_Media_Test_Image_Editor {
	return new Cover_Media_Test_Image_Editor( $source ); }
function free_library_image_editor_supports_mime( string $mime ): bool {
	unset( $mime );
	return false; }

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-cover-derivatives.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-media-controller.php';

class Free_Library_REST_API {
	public static function instance(): self {
		return new self(); }
	public function get_namespace(): string {
		return 'free-library/v1'; }
}

class Free_Library_Database {
	public static function instance(): self {
		return new self(); }
	public function get_table_name( string $name ): string {
		return 'wp_free_library_' . $name; }
}

class Cover_Media_Endpoint_WPDB {
	public string $last_error = '';

	public function prepare( string $query, ...$args ): string {
		foreach ( $args as $argument ) {
			$query = preg_replace( '/%d/', (string) (int) $argument, $query, 1 );
		}
		return $query;
	}

	public function get_row( string $query ) {
		unset( $query );
		return $GLOBALS['cover_media_endpoint_item'] ?? null;
	}
}

class Free_Library_LMS_Projection_Classifier {
	public static function classify( $item ): array {
		unset( $item );
		return array( 'kind' => 'standalone' ); }
}

class Free_Library_Policy_Service {
	/** Nobody is limited here (ADR-0220). */
	public static function conceals_item( $item, int $user = 0 ): bool {
		return false;
	}
	public static function decide_item_metadata_view( $item, string $share_token ): array {
		unset( $item, $share_token );
		$GLOBALS['cover_media_endpoint_policy_calls'] = (int) ( $GLOBALS['cover_media_endpoint_policy_calls'] ?? 0 ) + 1;
		return array( 'allowed' => (bool) ( $GLOBALS['cover_media_endpoint_policy_allowed'] ?? false ) );
	}
}

function free_library_user_can_edit_item( $item ): bool {
	unset( $item );
	return false; }
function free_library_is_editor_or_admin(): bool {
	return false; }
function free_library_get_request_share_token( $request ): string {
	unset( $request );
	return ''; }
function is_user_logged_in(): bool {
	return false; }

class Cover_Media_Endpoint_Request implements ArrayAccess {
	private array $route;
	private array $params;

	public function __construct( array $route, array $params = array() ) {
		$this->route  = $route;
		$this->params = $params; }
	public function get_param( string $name ) {
		return $this->params[ $name ] ?? null; }
	public function get_header( string $name ): string {
		return (string) ( $this->params[ strtolower( $name ) ] ?? '' ); }
	public function offsetExists( $offset ): bool {
		return isset( $this->route[ $offset ] ); }
	public function offsetGet( $offset ): mixed {
		return $this->route[ $offset ] ?? null; }
	public function offsetSet( $offset, $value ): void {
		$this->route[ $offset ] = $value; }
	public function offsetUnset( $offset ): void {
		unset( $this->route[ $offset ] ); }
}

if ( '--authorization-before-304' === ( $argv[1] ?? '' ) ) {
	$endpoint_path                                  = (string) ( $argv[2] ?? '' );
	$GLOBALS['cover_media_endpoint_path']           = $endpoint_path;
	$GLOBALS['cover_media_endpoint_policy_allowed'] = false;
	$GLOBALS['cover_media_endpoint_policy_calls']   = 0;
	$GLOBALS['cover_media_endpoint_item']           = (object) array(
		'id'             => 17,
		'status'         => 'publish',
		'visibility'     => 'public',
		'access_level'   => 'default',
		'thumbnail_path' => 'cover.png',
		'og_image_path'  => 'cover.png',
		'lms_mode'       => 0,
	);
	$GLOBALS['wpdb']                                = new Cover_Media_Endpoint_WPDB();
	$matching_etag                                  = '"' . hash_file( 'sha256', $endpoint_path ) . '"';
	$response                                       = ( new Free_Library_REST_Media_Controller() )->serve_item_cover(
		new Cover_Media_Endpoint_Request(
			array(
				'id'      => 17,
				'profile' => 'thumbnail',
			),
			array( 'if-none-match' => $matching_etag )
		)
	);
	cover_media_assert( is_wp_error( $response ), 'authorization denial must return an error before conditional delivery' );
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed CLI regression status and counter; never rendered.
	echo $response->get_error_code() . '|policy:' . (int) $GLOBALS['cover_media_endpoint_policy_calls'] . "\n";
	exit( 0 );
}

$cover_media_source = $cover_media_root . '/uploads/free-library/items/item-1/cover.png';
wp_mkdir_p( dirname( $cover_media_source ) );
$cover_media_bytes = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl2nJ8AAAAASUVORK5CYII=', true );
cover_media_assert( false !== $cover_media_bytes && false !== file_put_contents( $cover_media_source, $cover_media_bytes ), 'image fixture must be written' );

$cover_media_extension = '' === $cover_cwebp_case ? 'png' : 'webp';
$cover_media_og        = dirname( $cover_media_source ) . '/cover-og.' . $cover_media_extension;
$cover_media_thumb     = dirname( $cover_media_source ) . '/cover-thumb.' . $cover_media_extension;
file_put_contents( $cover_media_og, 'old-og-output' );
file_put_contents( $cover_media_thumb, 'old-thumb-output' );
$GLOBALS['cover_media_root'] = $cover_media_root;

if ( '--cwebp-native' === $cover_cwebp_case ) {
	if ( ! function_exists( 'imagecreatetruecolor' ) || ! is_executable( FREE_LIBRARY_MEDIA_CWEBP_BIN ) ) {
		echo "Native cwebp proof requires GD and /usr/bin/cwebp.\n";
		exit( 77 );
	}
	$GLOBALS['cover_media_cwebp_mode'] = 'cwebp-only';
	foreach ( array( array( 400, 800 ), array( 1600, 900 ) ) as $cover_native_size ) {
		$cover_native_image = imagecreatetruecolor( $cover_native_size[0], $cover_native_size[1] );
		cover_media_assert( false !== $cover_native_image && imagepng( $cover_native_image, $cover_media_source ), 'GD prepares an owned native source.' );
		unset( $cover_native_image );
		$cover_native_source_hash = hash_file( 'sha256', $cover_media_source );
		$cover_native_result      = Free_Library_Cover_Derivatives::generate_derivatives_for_source( 'free-library/items/item-1/cover.png' );
		cover_media_assert( is_array( $cover_native_result ) && 'cwebp' === $cover_native_result['converter'], 'Actual cwebp completes both profiles.' );
		foreach ( array(
			'thumbnail' => 300,
			'og'        => 1200,
		) as $cover_native_profile => $cover_native_max_width ) {
			$cover_native_metadata = $cover_native_result['profiles'][ $cover_native_profile ];
			$cover_native_output   = ( new Free_Library_Local_Storage() )->get_readable_path( $cover_native_metadata['path'] );
			$cover_native_geometry = getimagesize( $cover_native_output );
			$cover_expected_width  = min( $cover_native_max_width, $cover_native_size[0] );
			$cover_expected_height = (int) round( $cover_native_size[1] * $cover_expected_width / $cover_native_size[0] );
			cover_media_assert( is_array( $cover_native_geometry ) && 'image/webp' === $cover_native_geometry['mime'] && $cover_expected_width === $cover_native_geometry[0] && $cover_expected_height === $cover_native_geometry[1], 'Actual WebP bytes retain fitted dimensions.' );
			cover_media_assert( $cover_native_geometry[0] === $cover_native_metadata['width'] && $cover_native_geometry[1] === $cover_native_metadata['height'] && filesize( $cover_native_output ) === $cover_native_metadata['bytes'], 'Reported profile metadata matches the native output.' );
		}
		cover_media_assert( hash_file( 'sha256', $cover_media_source ) === $cover_native_source_hash && ! glob( dirname( $cover_media_source ) . '/cover-*.tmp-*' ), 'Native conversion preserves source bytes and leaves no staging output.' );
	}
	echo "Native cwebp profiles passed.\n";
	exit( 0 );
}

if ( '' !== $cover_cwebp_case ) {
	$cover_native_mode                            = 'failed';
	Free_Library_Bounded_Native_Command::$handler = static function ( array $command ) use ( &$cover_native_mode, $cover_media_source, $cover_cwebp_case ): ?array {
		if ( '--cwebp-unavailable' === $cover_cwebp_case ) {
			return null;
		}
		if ( '-version' === ( $command[1] ?? '' ) ) {
			return array(
				'exit_code' => 0,
				'stdout'    => 'fixture',
				'stderr'    => '',
			);
		}
		if ( 'unavailable' === $cover_native_mode ) {
			return null;
		}
		$output_index = array_search( '-o', $command, true );
		cover_media_assert( is_int( $output_index ) && is_string( $command[ $output_index + 1 ] ?? null ), 'Native conversion supplies one output argument.' );
		$saved = ( new Cover_Media_Test_Image_Editor( $cover_media_source ) )->save( $command[ $output_index + 1 ], 'image/webp' );
		cover_media_assert( ! is_wp_error( $saved ), 'The native double writes only its fixture-owned temporary output.' );
		return array(
			'exit_code' => 'failed' === $cover_native_mode ? 23 : 0,
			'stdout'    => $cover_media_source,
			'stderr'    => $cover_media_source,
		);
	};

	$cover_native_cases = '--cwebp-unavailable' === $cover_cwebp_case
		? array( array( 'unavailable', 'auto', 'wp_image_editor', '' ) )
		: array(
			array( 'failed', 'cwebp-only', '', 'free_library_cover_cwebp_failed' ),
			array( 'unavailable', 'cwebp-only', '', 'free_library_cover_command_failed' ),
			array( 'failed', 'auto', 'wp_image_editor', '' ),
			array( 'unavailable', 'auto', 'wp_image_editor', '' ),
			array( 'success', 'cwebp-only', 'cwebp', '' ),
		);
	foreach ( $cover_native_cases as $cover_native_case ) {
		list( $cover_native_mode, $GLOBALS['cover_media_cwebp_mode'], $cover_expected_converter, $cover_expected_error ) = $cover_native_case;
		$cover_native_preimage = array( hash_file( 'sha256', $cover_media_og ), hash_file( 'sha256', $cover_media_thumb ) );
		$cover_native_result   = Free_Library_Cover_Derivatives::generate_derivatives_for_source( 'free-library/items/item-1/cover.png' );
		if ( '' !== $cover_expected_error ) {
			cover_media_assert( is_wp_error( $cover_native_result ) && $cover_expected_error === $cover_native_result->get_error_code(), 'Required conversion failures retain finite errors.' );
			cover_media_assert( false === strpos( $cover_native_result->get_error_message(), $cover_media_source ), 'Native diagnostics never enter the error message.' );
			cover_media_assert( array( hash_file( 'sha256', $cover_media_og ), hash_file( 'sha256', $cover_media_thumb ) ) === $cover_native_preimage, 'Failed conversion preserves both existing outputs.' );
		} else {
			cover_media_assert( is_array( $cover_native_result ) && $cover_expected_converter === $cover_native_result['converter'], 'Successful conversion or fallback reports its actual backend.' );
			cover_media_assert( $cover_expected_converter === $cover_native_result['profiles']['thumbnail']['converter'] && $cover_expected_converter === $cover_native_result['profiles']['og']['converter'], 'Both profiles retain exact backend metadata.' );
		}
		cover_media_assert( ! glob( dirname( $cover_media_source ) . '/cover-*.tmp-*' ), 'Native failures and promotion remove only their temporary outputs.' );
	}
	foreach ( Free_Library_Bounded_Native_Command::$calls as $cover_native_call ) {
		$cover_native_argv = $cover_native_call['command'];
		$cover_is_probe    = '-version' === ( $cover_native_argv[1] ?? '' );
		cover_media_assert( ( $cover_is_probe ? 2000 : 20000 ) === $cover_native_call['timeout_ms'] && 65536 === $cover_native_call['stdout_limit'] && 65536 === $cover_native_call['stderr_limit'], 'Each native operation supplies its fixed deadline and both output limits.' );
		if ( ! $cover_is_probe ) {
			cover_media_assert( array( FREE_LIBRARY_MEDIA_CWEBP_BIN, '-quiet', '-mt', '-metadata', 'none', '-q', '82', $cover_media_source, '-o' ) === array_slice( $cover_native_argv, 0, 9 ), 'Converter flags and paths remain separate literal argv entries.' );
		}
	}
	cover_media_assert( array() !== Free_Library_Bounded_Native_Command::$calls, 'The fixture exercised native admission or conversion.' );
	echo "Cwebp caller contracts passed.\n";
	exit( 0 );
}

$missing_source = Free_Library_Cover_Derivatives::generate_derivatives_for_source( 'free-library/items/item-1/missing.png' );
cover_media_assert( is_wp_error( $missing_source ) && 'free_library_cover_source_missing' === $missing_source->get_error_code(), 'missing source must report the exact source-missing error' );
cover_media_assert(
	true === hash_equals( hash( 'sha256', 'old-og-output' ), (string) hash_file( 'sha256', $cover_media_og ) )
	&& true === hash_equals( hash( 'sha256', 'old-thumb-output' ), (string) hash_file( 'sha256', $cover_media_thumb ) ),
	'missing source must preserve previous OG and thumbnail bytes'
);
cover_media_assert( ! glob( dirname( $cover_media_source ) . '/cover-*.png.tmp-*' ), 'missing source must leave no temporary derivative outputs' );

$invalid_source = Free_Library_Cover_Derivatives::generate_derivatives_for_source( 'free-library/items/item-1/cover-og.png' );
cover_media_assert( is_wp_error( $invalid_source ) && 'free_library_cover_source_invalid' === $invalid_source->get_error_code(), 'invalid PNG bytes must report the exact source-invalid error' );
cover_media_assert(
	true === hash_equals( hash( 'sha256', 'old-og-output' ), (string) hash_file( 'sha256', $cover_media_og ) )
	&& true === hash_equals( hash( 'sha256', 'old-thumb-output' ), (string) hash_file( 'sha256', $cover_media_thumb ) ),
	'invalid source must preserve previous OG and thumbnail bytes'
);
cover_media_assert( ! glob( dirname( $cover_media_source ) . '/cover-*.png.tmp-*' ), 'invalid source must leave no temporary derivative outputs' );

$oversize_relative = 'free-library/items/item-1/oversize.png';
$oversize_path     = $GLOBALS['cover_media_root'] . '/uploads/' . $oversize_relative;
$oversize_handle   = fopen( $oversize_path, 'wb' );
if ( ! is_resource( $oversize_handle ) || ! ftruncate( $oversize_handle, Free_Library_Cover_Derivatives::MAX_SOURCE_BYTES + 1 ) ) {
	cover_media_assert( false, 'oversize fixture must be created' );
}
fclose( $oversize_handle );
$oversize_source = Free_Library_Cover_Derivatives::generate_derivatives_for_source( $oversize_relative );
cover_media_assert( is_wp_error( $oversize_source ) && 'free_library_cover_source_too_large' === $oversize_source->get_error_code(), 'oversize source must fail with its finite byte-limit error' );
cover_media_assert(
	true === hash_equals( hash( 'sha256', 'old-og-output' ), (string) hash_file( 'sha256', $cover_media_og ) )
	&& true === hash_equals( hash( 'sha256', 'old-thumb-output' ), (string) hash_file( 'sha256', $cover_media_thumb ) ),
	'oversize source must preserve previous OG and thumbnail bytes'
);
cover_media_assert( ! glob( dirname( $cover_media_source ) . '/cover-*.tmp-*' ), 'oversize source must not start a conversion' );

$huge_dimensions_png = substr_replace( $cover_media_bytes, pack( 'N', 30000 ) . pack( 'N', 30000 ), 16, 8 );
$huge_ihdr_crc       = pack( 'N', crc32( substr( $huge_dimensions_png, 12, 17 ) ) );
$huge_dimensions_png = substr_replace( $huge_dimensions_png, $huge_ihdr_crc, 29, 4 );
$pixel_relative      = 'free-library/items/item-1/huge-pixels.png';
if ( false === file_put_contents( $GLOBALS['cover_media_root'] . '/uploads/' . $pixel_relative, $huge_dimensions_png ) ) {
	cover_media_assert( false, 'pixel fixture must be created' );
}
$pixel_source = Free_Library_Cover_Derivatives::generate_derivatives_for_source( $pixel_relative );
cover_media_assert( is_wp_error( $pixel_source ) && 'free_library_cover_source_dimensions_exceeded' === $pixel_source->get_error_code(), 'oversized image dimensions must fail with their finite pixel-limit error' );
cover_media_assert(
	true === hash_equals( hash( 'sha256', 'old-og-output' ), (string) hash_file( 'sha256', $cover_media_og ) )
	&& true === hash_equals( hash( 'sha256', 'old-thumb-output' ), (string) hash_file( 'sha256', $cover_media_thumb ) ),
	'oversized image dimensions must preserve previous OG and thumbnail bytes'
);
cover_media_assert( ! glob( dirname( $cover_media_source ) . '/cover-*.tmp-*' ), 'oversized image dimensions must not start a conversion' );

$GLOBALS['cover_media_return_invalid_saved_path'] = true;
$failed_promotion                                 = Free_Library_Cover_Derivatives::generate_derivatives_for_source( 'free-library/items/item-1/cover.png' );
cover_media_assert( is_wp_error( $failed_promotion ) && 'free_library_cover_wp_rename_failed' === $failed_promotion->get_error_code(), 'failed promotion must report the rename failure' );
cover_media_assert( 'old-og-output' === file_get_contents( $cover_media_og ), 'failed promotion must preserve the live old output' );
cover_media_assert( ! glob( $cover_media_og . '.tmp-*' ), 'failed promotion must remove the generated temporary output' );

$GLOBALS['cover_media_return_invalid_saved_path'] = false;
$successful_promotion                             = Free_Library_Cover_Derivatives::generate_derivatives_for_source( 'free-library/items/item-1/cover.png' );
cover_media_assert( ! is_wp_error( $successful_promotion ), 'successful promotion must complete' );
cover_media_assert( $cover_media_bytes === file_get_contents( $cover_media_og ) && $cover_media_bytes === file_get_contents( $cover_media_thumb ), 'successful promotion must publish complete replacement outputs' );
$cover_media_profiles = $successful_promotion['profiles'] ?? array();
$thumbnail_profile    = is_array( $cover_media_profiles['thumbnail'] ?? null ) ? $cover_media_profiles['thumbnail'] : array();
$og_profile           = is_array( $cover_media_profiles['og'] ?? null ) ? $cover_media_profiles['og'] : array();
cover_media_assert(
	'free-library/items/item-1/cover-thumb.png' === ( $thumbnail_profile['path'] ?? null )
	&& 'thumbnail' === ( $thumbnail_profile['profile'] ?? null )
	&& 1 === ( $thumbnail_profile['width'] ?? null )
	&& 1 === ( $thumbnail_profile['height'] ?? null )
	&& strlen( $cover_media_bytes ) === ( $thumbnail_profile['bytes'] ?? null )
	&& 'wp_image_editor' === ( $thumbnail_profile['converter'] ?? null ),
	'thumbnail profile must report its path, label, dimensions, bytes and converter'
);
cover_media_assert(
	'free-library/items/item-1/cover-og.png' === ( $og_profile['path'] ?? null )
	&& 'og' === ( $og_profile['profile'] ?? null )
	&& 1 === ( $og_profile['width'] ?? null )
	&& 1 === ( $og_profile['height'] ?? null )
	&& strlen( $cover_media_bytes ) === ( $og_profile['bytes'] ?? null )
	&& 'wp_image_editor' === ( $og_profile['converter'] ?? null ),
	'OG profile must report its path, label, dimensions, bytes and converter'
);
cover_media_assert( ! glob( dirname( $cover_media_source ) . '/cover-*.png.tmp-*' ), 'successful promotion must leave no temporary outputs' );

$cover_media_delivery = dirname( $cover_media_source ) . '/delivery.png';
file_put_contents( $cover_media_delivery, 'ABCD' );
$public = Free_Library_REST_Media_Controller::build_cover_response( $cover_media_delivery, true );
cover_media_assert( ! is_wp_error( $public ) && 200 === $public['status'] && 4 === $public['length'], 'public cover must serve a 200 with the exact length' );
$first_etag = $public['etag'];
cover_media_assert( '"' . hash( 'sha256', 'ABCD' ) . '"' === $first_etag, 'public cover ETag must be the quoted content SHA256' );
cover_media_assert( 'public, max-age=0, must-revalidate' === $public['headers']['Cache-Control'], 'public cover must require revalidation' );
$mtime = filemtime( $cover_media_delivery );
file_put_contents( $cover_media_delivery, 'WXYZ' );
touch( $cover_media_delivery, false === $mtime ? time() : $mtime );
$changed = Free_Library_REST_Media_Controller::build_cover_response( $cover_media_delivery, true );
cover_media_assert( ! is_wp_error( $changed ) && 4 === $changed['length'] && $first_etag !== $changed['etag'], 'same-size byte changes must alter the ETag even when mtime is preserved' );
$not_modified = Free_Library_REST_Media_Controller::build_cover_response( $cover_media_delivery, true, $changed['etag'] );
cover_media_assert( ! is_wp_error( $not_modified ) && 304 === $not_modified['status'] && ! isset( $not_modified['headers']['Content-Length'] ), 'matching If-None-Match must produce a bodyless 304 without Content-Length' );
$mismatch = Free_Library_REST_Media_Controller::build_cover_response( $cover_media_delivery, true, $first_etag );
cover_media_assert( ! is_wp_error( $mismatch ) && 200 === $mismatch['status'] && '4' === $mismatch['headers']['Content-Length'], 'mismatched If-None-Match must serve a 200 with the exact length' );
$private = Free_Library_REST_Media_Controller::build_cover_response( $cover_media_delivery, false, $changed['etag'] );
cover_media_assert( ! is_wp_error( $private ) && 200 === $private['status'] && 'private, no-store, max-age=0' === $private['headers']['Cache-Control'] && ! isset( $private['headers']['ETag'] ), 'private cover caching must remain no-store and ignore conditional public delivery' );
$missing = Free_Library_REST_Media_Controller::build_cover_response( $cover_media_delivery . '.missing', true );
cover_media_assert( is_wp_error( $missing ) && 'cover_not_found' === $missing->get_error_code(), 'source read failure must fail safely before emitting an ETag' );

cover_media_assert( stream_wrapper_register( 'cover-signed-size', Cover_Media_Signed_Size_Stream::class ), 'signed native-size fixture must register' );
foreach ( array( true, false ) as $public_cache ) {
	$negative = Free_Library_REST_Media_Controller::build_cover_response( 'cover-signed-size://fixture', $public_cache );
	cover_media_assert( is_wp_error( $negative ) && 'cover_not_found' === $negative->get_error_code() && 404 === $negative->get_error_data()['status'], 'negative native size must refuse both public and private cover metadata' );
}
cover_media_assert( stream_wrapper_unregister( 'cover-signed-size' ), 'signed native-size fixture must unregister' );

$authorization_command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --authorization-before-304 ' . escapeshellarg( $cover_media_delivery );
$authorization_process = proc_open(
	$authorization_command,
	array(
		1 => array( 'pipe', 'w' ),
		2 => array( 'pipe', 'w' ),
	),
	$authorization_pipes
);
cover_media_assert( is_resource( $authorization_process ), 'authorization ordering child must start' );
$authorization_output = stream_get_contents( $authorization_pipes[1] );
$authorization_error  = stream_get_contents( $authorization_pipes[2] );
fclose( $authorization_pipes[1] );
fclose( $authorization_pipes[2] );
cover_media_assert( 0 === proc_close( $authorization_process ) && "rest_forbidden|policy:1\n" === $authorization_output, 'authorization checks must run before a matching conditional 304: ' . $authorization_error );

echo "Cover media lifecycle regression passed.\n";

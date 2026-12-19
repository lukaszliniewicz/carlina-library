<?php // phpcs:ignore WordPress.Files.FileName -- The standalone fixture owns its WordPress doubles at the repository test path.
/**
 * Preview cleanup outcomes against the actual disposable local storage driver.
 *
 * @package FreeLibraryTests
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- One fixture owns the finite error, response and request doubles.
// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- One isolated fixture owns its WordPress doubles and assertions.
declare( strict_types=1 );

$root = sys_get_temp_dir() . '/fl-preview-cleanup-' . bin2hex( random_bytes( 8 ) );
define( 'ABSPATH', $root . '/public/' );
define( 'FREE_LIBRARY_PRIVATE_MEDIA_DIR', $root . '/private' );
define( 'FREE_LIBRARY_PLUGIN_DIR', dirname( __DIR__ ) . '/free-library/' );

/** Minimal WordPress error used by the actual storage driver. */
final class WP_Error {

	/**
	 * Store a finite failure.
	 *
	 * @param string $code Failure code.
	 * @param string $message Failure message.
	 * @param array  $data Failure details.
	 */
	public function __construct( private string $code = '', private string $message = '', private array $data = array() ) {}

	/**
	 * Return the stored failure code.
	 *
	 * @return string Failure code.
	 */
	public function get_error_code(): string {
		return $this->code;
	}

	/**
	 * Return the stored failure message.
	 *
	 * @return string Failure message.
	 */
	public function get_error_message(): string {
		return $this->message;
	}

	/**
	 * Return the stored failure details.
	 *
	 * @return array Failure details.
	 */
	public function get_error_data(): array {
		return $this->data;
	}
}

/** Minimal successful REST response. */
final class WP_REST_Response {

	/**
	 * Store the actual endpoint result.
	 *
	 * @param array $data Response fields.
	 * @param int   $status HTTP status.
	 */
	public function __construct( private array $data, private int $status = 200 ) {}

	/**
	 * Return the stored response fields.
	 *
	 * @return array Response fields.
	 */
	public function get_data(): array {
		return $this->data;
	}

	/**
	 * Return the stored http status.
	 *
	 * @return int HTTP status.
	 */
	public function get_status(): int {
		return $this->status;
	}
}

/** Minimal request for the actual endpoint. */
final class Preview_Cleanup_Request {

	/**
	 * Store explicit input.
	 *
	 * @param array $params Request parameters.
	 */
	public function __construct( private array $params ) {}

	/**
	 * Return the stored request parameters.
	 *
	 * @return array Request parameters.
	 */
	public function get_params(): array {
		return $this->params;
	}
}

/**
 * Identify the fixture's finite errors.
 *
 * @param mixed $value Candidate error.
 * @return bool Whether the value is an error.
 */
function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}

/**
 * Keep fixed messages untranslated in the standalone fixture.
 *
 * @param string $value Message.
 * @return string Message.
 */
function __( string $value ): string {
	return $value;
}

/**
 * Match the scalar sanitation needed by this endpoint.
 *
 * @param mixed $value Candidate text.
 * @return string Plain text.
 */
function sanitize_text_field( $value ): string {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- This standalone scalar double has no WordPress bootstrap.
	return is_scalar( $value ) ? trim( strip_tags( (string) $value ) ) : '';
}

/**
 * Normalize only the synthetic local paths.
 *
 * @param string $path Local path.
 * @return string Normalized path.
 */
function wp_normalize_path( string $path ): string {
	return str_replace( '\\', '/', $path );
}

/**
 * Append one path separator.
 *
 * @param string $path Local path.
 * @return string Path with separator.
 */
function trailingslashit( string $path ): string {
	return rtrim( $path, '/\\' ) . '/';
}

/**
 * Preserve the configured private root.
 *
 * @param string $hook Filter name.
 * @param mixed  $value Filter value.
 * @return mixed Unchanged value.
 */
function apply_filters( string $hook, $value ) {
	unset( $hook );
	return $value;
}

/**
 * Supply only the fixture-owned upload root and observe initialization.
 *
 * @param mixed $time Unused WordPress argument.
 * @param bool  $create Whether initialization is requested.
 * @return array Synthetic upload configuration.
 * @throws RuntimeException For the selected synthetic constructor fault.
 */
function wp_upload_dir( $time = null, bool $create = true ): array {
	unset( $time );
	if ( ! empty( $GLOBALS['preview_cleanup_constructor_fault'] ) ) {
		throw new RuntimeException( 'injected-private-preview-diagnostic' );
	}
	if ( $create ) {
		++$GLOBALS['preview_cleanup_initializations'];
		if ( ! is_dir( ABSPATH . 'uploads' ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Create only the fixture-owned synthetic upload root.
			mkdir( ABSPATH . 'uploads', 0700, true );
		}
	}
	return array( 'basedir' => ABSPATH . 'uploads' );
}

/**
 * Emulate the existing uploader gate, including its administrator override.
 *
 * @param string $reference Candidate reference.
 * @return bool Existing owner decision.
 * @throws RuntimeException For the selected synthetic authority fault.
 */
function free_library_current_user_owns_temp_preview( string $reference ): bool {
	if ( ! empty( $GLOBALS['preview_cleanup_authority_fault'] ) ) {
		throw new RuntimeException( 'injected-private-authority-diagnostic' );
	}
	return ! empty( $GLOBALS['preview_cleanup_admin'] )
		|| 1 === preg_match( '#\A(?:free-library/)?temp/u7-[A-Za-z0-9]{12}-[^/]+\z#', $reference );
}

/**
 * Assert actual endpoint and filesystem behavior.
 *
 * @param bool   $condition Required fact.
 * @param string $message Finite failure description.
 * @throws RuntimeException When an expected fact is absent.
 */
function preview_cleanup_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Only the fixed test assertion strings in this file reach the CLI exception.
		throw new RuntimeException( $message );
	}
	++$GLOBALS['preview_cleanup_assertions'];
}

/**
 * Remove only the unique fixture root on every exit.
 *
 * @param string $path Owned path.
 */
function preview_cleanup_remove_owned( string $path ): void {
	if ( is_dir( $path ) && ! is_link( $path ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_scandir -- Traverse only this fixture's new unique root.
		foreach ( scandir( $path ) as $entry ) {
			if ( '.' !== $entry && '..' !== $entry ) {
				preview_cleanup_remove_owned( $path . '/' . $entry );
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only an empty fixture-owned directory.
		rmdir( $path );
	} elseif ( file_exists( $path ) || is_link( $path ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove only a fixture-owned file or symlink.
		unlink( $path );
	}
}

$GLOBALS['preview_cleanup_assertions']      = 0;
$GLOBALS['preview_cleanup_initializations'] = 0;
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-local-storage.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-uploads-controller.php';
$controller = ( new ReflectionClass( Free_Library_REST_Uploads_Controller::class ) )->newInstanceWithoutConstructor();
$nonce      = 'AbCdEf123456';
$base       = ABSPATH . 'uploads/free-library/';
$first      = 'free-library/temp/u7-' . $nonce . '-first.jpg';
$selected   = 'free-library/temp/u7-' . $nonce . '-selected.jpg';
$directory  = 'free-library/temp/u7-' . $nonce . '-directory.jpg';
$foreign    = 'free-library/temp/u8-' . $nonce . '-foreign.jpg';
$canonical  = 'free-library/items/item_1/cover.jpg';

try {
	$empty = $controller->cleanup_previews( new Preview_Cleanup_Request( array() ) );
	preview_cleanup_assert( $empty instanceof WP_REST_Response && 200 === $empty->get_status() && ! is_dir( ABSPATH . 'uploads' ), 'Empty preview cleanup must remain filesystem-inert.' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Seed only this fixture's unique temporary namespace.
	mkdir( $base . 'temp', 0700, true );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- A directory supplies a real native storage failure, not a mocked return.
	mkdir( ABSPATH . 'uploads/' . $directory, 0700 );
	foreach ( array( $first, $selected, $foreign ) as $reference ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Seed fixed synthetic preview bytes in the owned root.
		file_put_contents( ABSPATH . 'uploads/' . $reference, 'synthetic-preview' );
	}
	$result = $controller->cleanup_previews(
		new Preview_Cleanup_Request(
			array(
				'all_ids'     => array( $first, $directory, $selected, $foreign, 'temp/u7-' . $nonce . '-first.jpg' ),
				'selected_id' => $selected,
			)
		)
	);
	preview_cleanup_assert( is_wp_error( $result ) && 'preview_cleanup_failed' === $result->get_error_code(), 'A native preview deletion failure must not be acknowledged as complete.' );
	$data = $result->get_error_data();
	preview_cleanup_assert( 500 === $data['status'] && 1 === $data['deleted'] && array( $directory ) === $data['failed_ids'], 'Partial preview cleanup must count only literal successes and deduplicate equivalent references.' );
	preview_cleanup_assert( ! file_exists( ABSPATH . 'uploads/' . $first ) && is_dir( ABSPATH . 'uploads/' . $directory ) && is_file( ABSPATH . 'uploads/' . $selected ) && is_file( ABSPATH . 'uploads/' . $foreign ), 'Failed, selected and foreign previews must survive partial cleanup.' );
	preview_cleanup_assert( 0 === $GLOBALS['preview_cleanup_initializations'], 'Cleanup must not initialize storage as a side effect.' );
	$retry = $controller->cleanup_previews( new Preview_Cleanup_Request( array( 'all_ids' => array( $first ) ) ) );
	preview_cleanup_assert( $retry instanceof WP_REST_Response && 1 === $retry->get_data()['deleted'], 'An already-absent valid preview is an idempotent successful removal.' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Seed only the synthetic canonical-cover directory.
	mkdir( dirname( ABSPATH . 'uploads/' . $canonical ), 0700, true );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- This synthetic canonical file must survive even administrator cleanup.
	file_put_contents( ABSPATH . 'uploads/' . $canonical, 'canonical-cover' );
	$GLOBALS['preview_cleanup_admin'] = true;
	$admin                            = $controller->cleanup_previews( new Preview_Cleanup_Request( array( 'all_ids' => array( $canonical, $foreign, 'free-library/temp/.htaccess', '../outside' ) ) ) );
	preview_cleanup_assert( $admin instanceof WP_REST_Response && 1 === $admin->get_data()['deleted'] && is_file( ABSPATH . 'uploads/' . $canonical ) && ! file_exists( ABSPATH . 'uploads/' . $foreign ), 'An administrator override must remain inside generated-preview storage.' );
	$GLOBALS['preview_cleanup_constructor_fault'] = true;
	$unavailable                                  = $controller->cleanup_previews( new Preview_Cleanup_Request( array( 'all_ids' => array( $selected ) ) ) );
	unset( $GLOBALS['preview_cleanup_constructor_fault'] );
	preview_cleanup_assert( is_wp_error( $unavailable ) && 0 === $unavailable->get_error_data()['deleted'] && array( $selected ) === $unavailable->get_error_data()['failed_ids'] && is_file( ABSPATH . 'uploads/' . $selected ), 'An unavailable storage constructor must return a finite retained result.' );
	$GLOBALS['preview_cleanup_authority_fault'] = true;
	$unknown                                    = $controller->cleanup_previews( new Preview_Cleanup_Request( array( 'all_ids' => array( $selected ) ) ) );
	unset( $GLOBALS['preview_cleanup_authority_fault'] );
	preview_cleanup_assert( is_wp_error( $unknown ) && array( $selected ) === $unknown->get_error_data()['failed_ids'] && is_file( ABSPATH . 'uploads/' . $selected ), 'Unknown preview authority must retain the file and report failure.' );
	foreach ( array( $result, $unavailable, $unknown ) as $failure ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Inspect only fixed synthetic response data, without adding another WordPress double.
		$serialized = json_encode( array( $failure->get_error_message(), $failure->get_error_data() ), JSON_THROW_ON_ERROR );
		preview_cleanup_assert( ! str_contains( $serialized, 'injected-private-' ) && ! str_contains( $serialized, $root ), 'Preview failures must not expose internal diagnostics or paths.' );
	}
} finally {
	preview_cleanup_remove_owned( $root );
}

// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Fixed standalone test summary only.
fwrite( STDOUT, 'Preview cleanup: ' . $GLOBALS['preview_cleanup_assertions'] . " assertions passed.\n" );

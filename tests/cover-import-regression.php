<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Isolated fixture supplies WordPress runtime doubles.
/**
 * Real cover-fetch composition with synthetic WordPress import effects.
 *
 * @package FreeLibrary\Tests
 */

declare( strict_types=1 );

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, Universal.Files.SeparateFunctionsFromOO.Mixed -- This isolated fixture supplies the finite WordPress runtime doubles together.

if ( ! isset( $argv[1] ) ) {
	foreach ( array( 'neutral', 'network', 'failed', 'no_upload', 'anonymous', 'sideload_failed' ) as $scenario ) {
		$process = proc_open(
			array( PHP_BINARY, __FILE__, $scenario ),
			array(
				0 => array( 'pipe', 'r' ),
				1 => array( 'pipe', 'w' ),
				2 => array( 'pipe', 'w' ),
			),
			$pipes
		);
		if ( ! is_resource( $process ) ) {
			throw new RuntimeException( 'Cover import child could not start.' );
		}
		fclose( $pipes[0] );
		$output      = stream_get_contents( $pipes[1] );
		$child_error = stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		if ( 0 !== proc_close( $process ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Captured synthetic child diagnostics remain CLI-only.
			throw new RuntimeException( 'Cover import composition failed: ' . htmlspecialchars( $scenario . ' ' . $output . $child_error, ENT_QUOTES, 'UTF-8' ) );
		}
	}
	echo "Cover import composition passed.\n";
	return;
}

$scenario = $argv[1];
$scratch  = sys_get_temp_dir() . '/fl-cover-import-' . bin2hex( random_bytes( 8 ) );
if ( ! mkdir( $scratch . '/wp-admin/includes', 0700, true ) ) {
	throw new RuntimeException( 'Cover import scratch directory could not be created.' );
}
define( 'ABSPATH', $scratch . '/' );
foreach ( array( 'media', 'file', 'image' ) as $include ) {
	touch( ABSPATH . 'wp-admin/includes/' . $include . '.php' );
}
foreach ( array( 'http_proxy', 'https_proxy', 'all_proxy', 'HTTP_PROXY', 'HTTPS_PROXY', 'ALL_PROXY' ) as $variable ) {
	putenv( $variable );
}

/** Minimal WordPress error value for this isolated process. */
final class WP_Error {
	/**
	 * Initialize the controlled error.
	 *
	 * @param string $code Error code.
	 * @param string $message Safe message.
	 * @param array  $data Error metadata.
	 */
	public function __construct( private string $code, private string $message = '', private array $data = array() ) {}
	/**
	 * Return the controlled fixture value.
	 *
	 * @return string Error code.
	 */
	public function get_error_code(): string {
		return $this->code;
	}
	/**
	 * Return the controlled fixture value.
	 *
	 * @return string Error message.
	 */
	public function get_error_message(): string {
		return $this->message;
	}
	/**
	 * Return the controlled fixture value.
	 *
	 * @return array Error metadata.
	 */
	public function get_error_data(): array {
		return $this->data;
	}
}
/** Minimal REST result retaining the native status/data interface. */
final class WP_REST_Response {
	/**
	 * Initialize the response.
	 *
	 * @param mixed $data Controlled response.
	 * @param int   $status HTTP status.
	 */
	public function __construct( private mixed $data, private int $status = 200 ) {}
	/**
	 * Return the controlled fixture value.
	 *
	 * @return mixed Controlled response data.
	 */
	public function get_data(): mixed {
		return $this->data;
	}
	/**
	 * Return the controlled fixture value.
	 *
	 * @return int HTTP status.
	 */
	public function get_status(): int {
		return $this->status;
	}
}
/** Namespace-only REST host with no route or database effects. */
final class Free_Library_REST_API {
	/**
	 * Return the controlled fixture value.
	 *
	 * @return self Controlled host.
	 */
	public static function instance(): self {
		return new self();
	}
	/**
	 * Return the controlled fixture value.
	 *
	 * @return string Canonical REST namespace.
	 */
	public function get_namespace(): string {
		return 'free-library/v1';
	}
}
/** Fixed ISBN request without a remote metadata provider. */
final class Cover_Import_Request {
	/**
	 * Read one synthetic parameter.
	 *
	 * @param string $name Parameter name.
	 * @return mixed Known value or null.
	 */
	public function get_param( string $name ): mixed {
		return array(
			'isbn'   => '9780000000002',
			'source' => 'openlibrary',
		)[ $name ] ?? null;
	}
}
/**
 * Identify a fixture error.
 *
 * @param mixed $value Candidate.
 * @return bool Whether it is the native-shaped error.
 */
function is_wp_error( mixed $value ): bool {
	return $value instanceof WP_Error;
}
/**
 * Preserve internal text in the isolated process.
 *
 * @param string $value Text.
 * @param string $domain Domain.
 * @return string Text.
 */
function __( string $value, string $domain = '' ): string {
	return $value;
}
/**
 * Return the controlled fixture value.
 *
 * @return bool Controlled authentication state.
 */
function is_user_logged_in(): bool {
	return 'anonymous' !== $GLOBALS['scenario'];
}
/**
 * Return the selected upload capability.
 *
 * @param string $capability Capability name.
 * @return bool Current fixture authority.
 */
function current_user_can( string $capability ): bool {
	return 'upload_files' === $capability && 'no_upload' !== $GLOBALS['scenario'];
}
/**
 * Normalize the fixed request text.
 *
 * @param mixed $value Controlled text.
 * @return string Text.
 */
function sanitize_text_field( mixed $value ): string {
	return trim( (string) $value );
}
/**
 * Produce the controlled temporary basename.
 *
 * @param mixed $value Controlled title.
 * @return string Basename.
 */
function sanitize_title( mixed $value ): string {
	return strtolower( str_replace( ' ', '-', (string) $value ) );
}
/**
 * Parse only this fixture's controlled URL values.
 *
 * @param string $url URL.
 * @param int    $component Selected component.
 * @return array|string|int|null|false Native parser result.
 */
function wp_parse_url( string $url, int $component = -1 ): array|string|int|null|false {
	return parse_url( $url, $component );
}
/**
 * Allocate a path inside the owned scratch directory.
 *
 * @param string $name Controlled filename.
 * @return string Owned temporary path.
 */
function wp_tempnam( string $name ): string {
	++$GLOBALS['cover_import_temp_calls'];
	return ABSPATH . $name;
}
/**
 * Observe sideload inputs without a WordPress database.
 *
 * @param array  $file Controlled file descriptor.
 * @param int    $parent Attachment parent.
 * @param string $title Expected title.
 * @return int|WP_Error Controlled attachment outcome.
 */
function media_handle_sideload( array $file, int $parent, string $title ): int|WP_Error {
	++$GLOBALS['cover_import_sideload_calls'];
	cover_import_assert( 0 === $parent && 'Synthetic Book' === $title && 'image-payload' === file_get_contents( $file['tmp_name'] ), 'Sideload did not receive the selected temporary cover bytes.' );
	return 'sideload_failed' === $GLOBALS['scenario'] ? new WP_Error( 'synthetic_sideload_failure' ) : 77;
}
/**
 * Resolve the controlled attachment.
 *
 * @param int $id Attachment identity.
 * @return string Synthetic thumbnail URL.
 */
function wp_get_attachment_thumb_url( int $id ): string {
	cover_import_assert( 77 === $id, 'Wrong sideload attachment identity.' );
	return 'https://attachment.fixture.invalid/77.png';
}
/**
 * Require an observed composition invariant.
 *
 * @param bool   $condition Expected state.
 * @param string $message Safe diagnostic.
 * @return void
 * @throws RuntimeException For a failed assertion.
 */
function cover_import_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Controlled standalone CLI assertion, not an HTML response.
		throw new RuntimeException( $message );
	}
}

$GLOBALS['cover_import_temp_calls']     = 0;
$GLOBALS['cover_import_sideload_calls'] = 0;
$GLOBALS['cover_import_provider_calls'] = 0;
$GLOBALS['cover_import_direct_calls']   = 0;
if ( 'network' === $scenario ) {
	/**
	 * Serve one controlled host contract result.
	 *
	 * @param mixed $url Requested synthetic URL.
	 * @param array $options Fixed fetch bounds.
	 * @return array Controlled resource.
	 */
	function iarf_fetch_safe_public_resource( mixed $url, array $options ): array {
		++$GLOBALS['cover_import_provider_calls'];
		cover_import_assert( 'https://cover.fixture.invalid/book.png' === $url && 8388608 === $options['maximum_bytes'] && 15000 === $options['timeout_ms'] && array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' ) === $options['content_types'], 'Network cover contract changed.' );
		return array(
			'body'         => 'image-payload',
			'content_type' => 'image/png',
			'bytes'        => 13,
			'url'          => $url,
		);
	}
}

try {
	require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-searches-controller.php';
	$metadata   = new class() extends Free_Library_Book_Metadata_Service {
		/**
		 * Count of controlled lookups.
		 *
		 * @var int
		 */
		public int $calls = 0;
		/**
		 * Return metadata without provider I/O.
		 *
		 * @param mixed $isbn Admitted ISBN.
		 * @param mixed $source Selected provider.
		 * @return array<string,string> Synthetic metadata.
		 */
		public function lookup_by_isbn( $isbn, $source ) {
			++$this->calls;
			return array(
				'title'         => 'Synthetic Book',
				'thumbnail_url' => 'https://cover.fixture.invalid/book.png',
			);
		}
	};
	$fetcher    = new Free_Library_Cover_Fetcher(
		static fn( string $host ): array => array( '93.184.216.34' ),
		static function ( string $url, array $addresses, array $options ): array|WP_Error {
			++$GLOBALS['cover_import_direct_calls'];
			return 'failed' === $GLOBALS['scenario']
				? new WP_Error( 'synthetic_transport_failure' )
				: array(
					'status'  => 200,
					'headers' => array( 'content-type' => 'image/png' ),
					'body'    => 'image-payload',
				);
		}
	);
	$controller = new Free_Library_REST_Searches_Controller();
	foreach ( array(
		'book_metadata' => $metadata,
		'cover_fetcher' => $fetcher,
	) as $property => $value ) {
		( new ReflectionProperty( $controller, $property ) )->setValue( $controller, $value );
	}
	$result = $controller->import_book( new Cover_Import_Request() );
	if ( 'anonymous' === $scenario ) {
		cover_import_assert( is_wp_error( $result ) && 401 === $result->get_error_data()['status'] && 0 === $metadata->calls, 'Anonymous import reached provider work.' );
	} else {
		cover_import_assert( $result instanceof WP_REST_Response && 200 === $result->get_status() && 1 === $metadata->calls, 'Import lost its nonfatal metadata result.' );
		$data    = $result->get_data()['data'];
		$success = in_array( $scenario, array( 'neutral', 'network' ), true );
		cover_import_assert( ( $success ? 77 : 0 ) === $data['thumbnail_id'], 'Import reported the wrong attachment outcome.' );
		cover_import_assert( ( $success ? 'https://attachment.fixture.invalid/77.png' : 'https://cover.fixture.invalid/book.png' ) === $data['thumbnail_url'], 'Import changed its preview/attachment result.' );
	}
	$expected_direct = in_array( $scenario, array( 'neutral', 'failed', 'sideload_failed' ), true ) ? 1 : 0;
	cover_import_assert( $expected_direct === $GLOBALS['cover_import_direct_calls'] && ( 'network' === $scenario ? 1 : 0 ) === $GLOBALS['cover_import_provider_calls'], 'Import bypassed a capability or provider owner.' );
	$expected_sideload = in_array( $scenario, array( 'neutral', 'network', 'sideload_failed' ), true ) ? 1 : 0;
	cover_import_assert( $expected_sideload === $GLOBALS['cover_import_temp_calls'] && $expected_sideload === $GLOBALS['cover_import_sideload_calls'], 'Failed fetch or missing upload authority reached temporary/sideload work.' );
	cover_import_assert( ! file_exists( ABSPATH . 'synthetic-book.png' ), 'Import retained its caller-owned temporary file.' );
} finally {
	foreach ( array( 'media', 'file', 'image' ) as $include ) {
		unlink( ABSPATH . 'wp-admin/includes/' . $include . '.php' );
	}
	foreach ( array( 'synthetic-book.png', 'synthetic-book.img' ) as $temporary ) {
		if ( file_exists( ABSPATH . $temporary ) ) {
			unlink( ABSPATH . $temporary );
		}
	}
	rmdir( ABSPATH . 'wp-admin/includes' );
	rmdir( ABSPATH . 'wp-admin' );
	rmdir( $scratch );
}

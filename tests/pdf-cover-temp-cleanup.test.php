<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- Preserve the project PHP fixture entry-point naming convention.
/**
 * Imagick fallback resource limits and exact system-file compensation.
 *
 * @package FreeLibraryTests
 */

if ( class_exists( 'Imagick' ) ) {
	$pipes = array();
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- Fixed extension-free PHP fixture argv with direct CLI output descriptors.
	$process = proc_open(
		array( PHP_BINARY, '-n', __FILE__ ),
		array(
			0 => array( 'file', '/dev/null', 'r' ),
			1 => STDOUT,
			2 => STDERR,
		),
		$pipes
	);
	if ( ! is_resource( $process ) ) {
		echo "FAIL: could not start the extension-free cleanup test\n";
		exit( 1 );
	}
	$pdf_cover_child_status = proc_close( $process );
	exit( 0 === $pdf_cover_child_status ? 0 : 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_PLUGIN_DIR', __DIR__ . '/fixtures/pdf-cover-cleanup/' );
define( 'FREE_LIBRARY_PDFTOPPM_BINARY', false );

require_once __DIR__ . '/fixtures/pdf-cover-preview/class-wp-error.php';

// The focused cleanup test runs with `php -n` so this executable seam does not
// depend on the host ImageMagick build or policy. The real helper still owns
// the page loop and system-path lifecycle under test.
if ( ! class_exists( 'Imagick' ) ) {
	require_once __DIR__ . '/fixtures/pdf-cover-preview/class-imagick.php';
}

/**
 * Preserve the WordPress error predicate.
 *
 * @param mixed $value Candidate result.
 * @return bool Whether it is an error.
 */
function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}

/**
 * Keep translation independent of a WordPress bootstrap.
 *
 * @param string $text   Source text.
 * @param string $domain Translation domain.
 * @return string Source text.
 */
function __( string $text, string $domain ): string {
	unset( $domain );
	return $text;
}

/**
 * Keep unrelated WordPress hook registration inert.
 *
 * @param string   $hook          Hook name.
 * @param callable $callback      Callback name.
 * @param int      $priority      Hook priority.
 * @param int      $accepted_args Argument count.
 * @return void
 */
function add_action( string $hook, $callback, int $priority = 10, int $accepted_args = 1 ): void {
	unset( $hook, $callback, $priority, $accepted_args );
}

/**
 * Return the synthetic preview owner.
 *
 * @return int Current principal.
 */
function get_current_user_id(): int {
	return 7;
}

/**
 * Supply an opaque filename component unique to this process.
 *
 * @param int  $length  Requested length.
 * @param bool $special Special-character selection.
 * @param bool $extra   Extra-character selection.
 * @return string Opaque filename component.
 */
function wp_generate_password( int $length, bool $special, bool $extra = false ): string {
	unset( $special, $extra );
	return substr( bin2hex( random_bytes( $length ) ), 0, $length );
}

/**
 * Preserve safe synthetic filenames.
 *
 * @param string $value Proposed filename.
 * @return string Sanitized filename.
 */
function sanitize_file_name( string $value ): string {
	return (string) preg_replace( '/[^A-Za-z0-9._-]/', '-', $value );
}

/**
 * Preserve the WordPress path helper.
 *
 * @param string $value Directory path.
 * @return string Path with one trailing slash.
 */
function trailingslashit( string $value ): string {
	return rtrim( $value, '/\\' ) . '/';
}

/**
 * Record the helper-owned system JPEG for the compensation assertion.
 *
 * @param string $directory System temporary directory.
 * @param string $filename  Unique synthetic filename.
 * @return string Basename.
 */
function wp_unique_filename( string $directory, string $filename ): string {
	$GLOBALS['pdf_cover_cleanup_path'] = trailingslashit( $directory ) . $filename;
	pdf_cover_cleanup_assert( ! file_exists( $GLOBALS['pdf_cover_cleanup_path'] ), 'The synthetic destination has no foreign preimage.' );
	return $filename;
}

require_once dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php';

/**
 * Fail through finally so synthetic inputs are removed on assertion failure.
 *
 * @param bool   $condition Observed invariant.
 * @param string $message   Finite failure description.
 * @return void
 * @throws RuntimeException On a failed assertion.
 */
function pdf_cover_cleanup_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The standalone CLI fixture emits only local assertion text.
		throw new RuntimeException( $message );
	}
}

$pdf_path = tempnam( sys_get_temp_dir(), 'free-library-cover-pdf-' );
pdf_cover_cleanup_assert( is_string( $pdf_path ), 'Allocate an exclusively owned synthetic PDF path.' );
$pdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 1 1] /Resources << >> /Contents 4 0 R >>\nendobj\n4 0 obj\n<< /Length 0 >>\nstream\n\nendstream\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
try {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write only the owned synthetic PDF preimage.
	file_put_contents( $pdf_path, $pdf );
	$result = free_library_generate_pdf_covers( $pdf_path, 'cleanup-test', 1 );
	pdf_cover_cleanup_assert( is_wp_error( $result ), 'A post-allocation upload exception must fail the cover operation.' );
	pdf_cover_cleanup_assert( 'imagick_error' === $result->get_error_code() && false === strpos( $result->get_error_message(), 'deliberate post-allocation failure' ), 'The legacy failure code remains finite while private exception details stay out of the response.' );
	pdf_cover_cleanup_assert( 256 * 1024 * 1024 === ( $GLOBALS['pdf_cover_resource_limits'][ Imagick::RESOURCETYPE_MEMORY ] ?? 0 ), 'The ImageMagick memory limit must be expressed in bytes.' );
	pdf_cover_cleanup_assert( 512 * 1024 * 1024 === ( $GLOBALS['pdf_cover_resource_limits'][ Imagick::RESOURCETYPE_MAP ] ?? 0 ), 'The ImageMagick map limit must be expressed in bytes.' );
	pdf_cover_cleanup_assert( 1024 * 1024 * 1024 === ( $GLOBALS['pdf_cover_resource_limits'][ Imagick::RESOURCETYPE_DISK ] ?? 0 ), 'The ImageMagick disk limit must be expressed in bytes.' );
	pdf_cover_cleanup_assert( isset( $GLOBALS['pdf_cover_cleanup_path'] ) && ! is_file( $GLOBALS['pdf_cover_cleanup_path'] ), 'A known system JPEG path must be removed after a post-allocation exception.' );
} finally {
	unlink( $pdf_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove only this fixture's tempnam source.
	if ( isset( $GLOBALS['pdf_cover_cleanup_path'] ) && is_file( $GLOBALS['pdf_cover_cleanup_path'] ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove only a helper-owned system JPEG recorded by this fixture.
		unlink( $GLOBALS['pdf_cover_cleanup_path'] );
	}
}

echo "PDF cover temp-cleanup tests passed.\n";

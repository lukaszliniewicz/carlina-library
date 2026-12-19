<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- Preserve the project PHP fixture entry-point naming convention.
/**
 * Shared PDF-preview selection, storage and cleanup against the real adapter.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

/**
 * Fail through finally blocks so owned resources are still removed.
 *
 * @param bool   $condition Observed invariant.
 * @param string $message   Finite failure description.
 * @return void
 * @throws RuntimeException On a failed assertion.
 */
function pdf_preview_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Standalone CLI assertion text never reaches a browser response.
		throw new RuntimeException( $message );
	}
}

/**
 * Remove only an exclusively owned flat fixture directory.
 *
 * @param string $root Owned directory.
 * @return void
 */
function pdf_preview_cleanup( string $root ): void {
	foreach ( new DirectoryIterator( $root ) as $entry ) {
		if ( ! $entry->isDot() ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove only a fixture-owned file in the private flat directory.
			unlink( $entry->getPathname() );
		}
	}
	rmdir( $root ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only the fixture-owned private directory.
}

$pdf_preview_scenarios = array( 'success', 'single', 'minimum', 'disabled', 'missing', 'crop', 'invalid', 'no-backend', 'failed-no-imagick', 'missing-file', 'exception', 'partial' );
$pdf_preview_scenario  = $argv[1] ?? '';
if ( '' === $pdf_preview_scenario ) {
	$pdf_preview_controller = sys_get_temp_dir() . '/fl-preview-controller-' . bin2hex( random_bytes( 8 ) );
	pdf_preview_assert( mkdir( $pdf_preview_controller, 0700 ), 'Create the private controller directory.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Create only the private fixture root.
	try {
		foreach ( $pdf_preview_scenarios as $pdf_preview_case ) {
			$pdf_preview_pipes  = array();
			$pdf_preview_stdout = $pdf_preview_controller . '/stdout';
			$pdf_preview_stderr = $pdf_preview_controller . '/stderr';
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- Fixed PHP fixture argv with private file descriptors; no shell or application process launcher.
			$pdf_preview_process = proc_open(
				array( PHP_BINARY, '-n', '-d', 'display_errors=stderr', __FILE__, $pdf_preview_case ),
				array(
					1 => array( 'file', $pdf_preview_stdout, 'w' ),
					2 => array( 'file', $pdf_preview_stderr, 'w' ),
				),
				$pdf_preview_pipes
			);
			pdf_preview_assert( is_resource( $pdf_preview_process ), 'Start an extension-free integration process.' );
			$pdf_preview_status = proc_close( $pdf_preview_process );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only the bounded fixture's owned stderr file.
			$pdf_preview_error = file_get_contents( $pdf_preview_stderr );
			pdf_preview_assert( 0 === $pdf_preview_status && '' === $pdf_preview_error, 'Integration case ' . $pdf_preview_case . ' failed: ' . $pdf_preview_error );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Decode the fixed local fixture receipt without a WordPress bootstrap.
			$pdf_preview_receipt = json_decode( (string) file_get_contents( $pdf_preview_stdout ), true, 512, JSON_THROW_ON_ERROR );
			pdf_preview_assert( ( $pdf_preview_receipt['scenario'] ?? null ) === $pdf_preview_case, 'The isolated case returned its exact receipt.' );
		}
	} finally {
		pdf_preview_cleanup( $pdf_preview_controller );
	}
	echo "PDF cover Poppler integration tests passed.\n";
	exit( 0 );
}

pdf_preview_assert( in_array( $pdf_preview_scenario, $pdf_preview_scenarios, true ), 'Select a declared integration case.' );
umask( 0077 );
define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_PLUGIN_DIR', __DIR__ . '/fixtures/pdf-cover-preview/' );

require_once __DIR__ . '/fixtures/pdf-cover-preview/class-wp-error.php';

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
 * Leave the helper's unrelated WordPress hook registration inert.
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
	return 17;
}

/**
 * Supply a unique opaque filename component.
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
 * Preserve the system path and record it for absence assertions.
 *
 * @param string $directory System temporary directory.
 * @param string $filename  Unique synthetic filename.
 * @return string Basename.
 */
function wp_unique_filename( string $directory, string $filename ): string {
	$path = rtrim( $directory, '/\\' ) . '/' . $filename;
	pdf_preview_assert( ! file_exists( $path ), 'The synthetic destination has no foreign preimage.' );
	$GLOBALS['pdf_preview_system_paths'][] = $path;
	return $filename;
}

/**
 * Preserve the WordPress path helper.
 *
 * @param string $path Directory path.
 * @return string Path with one trailing slash.
 */
function trailingslashit( string $path ): string {
	return rtrim( $path, '/\\' ) . '/';
}

$pdf_preview_root = sys_get_temp_dir() . '/fl-preview-integration-' . bin2hex( random_bytes( 8 ) );
pdf_preview_assert( mkdir( $pdf_preview_root, 0700 ), 'Create the private integration directory.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Create only the private fixture root.
$GLOBALS['pdf_preview_scenario']     = $pdf_preview_scenario;
$GLOBALS['pdf_preview_upload_calls'] = 0;
$GLOBALS['pdf_preview_saved']        = array();
$GLOBALS['pdf_preview_deleted']      = array();
$GLOBALS['pdf_preview_system_paths'] = array();
$GLOBALS['pdf_cover_imagick_reads']  = array();

try {
	foreach ( array( 'pdftoppm', 'pdfinfo' ) as $pdf_preview_tool ) {
		$pdf_preview_destination = $pdf_preview_root . '/' . $pdf_preview_tool;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Admit only the exact static fake executable in this fixture-owned directory.
		pdf_preview_assert( copy( __DIR__ . '/fixtures/poppler/fake-poppler.php', $pdf_preview_destination ) && chmod( $pdf_preview_destination, 0700 ), 'Install an exact static fixture executable.' );
	}
	$pdf_preview_disabled = in_array( $pdf_preview_scenario, array( 'disabled', 'no-backend', 'missing-file' ), true );
	define( 'FREE_LIBRARY_PDFTOPPM_BINARY', $pdf_preview_disabled ? false : $pdf_preview_root . ( 'missing' === $pdf_preview_scenario ? '/absent' : '/pdftoppm' ) );
	$pdf_preview_fallback = in_array( $pdf_preview_scenario, array( 'disabled', 'missing', 'crop', 'invalid', 'missing-file' ), true );
	if ( $pdf_preview_fallback ) {
		require_once __DIR__ . '/fixtures/pdf-cover-preview/class-imagick.php';
	}
	$pdf_preview_count   = 'single' === $pdf_preview_scenario ? 1 : 3;
	$pdf_preview_maximum = 'minimum' === $pdf_preview_scenario ? 1 : 3;
	$pdf_preview_pages   = array();
	foreach ( range( 1, $pdf_preview_count ) as $pdf_preview_number ) {
		$pdf_preview_pages[ $pdf_preview_number ] = array(
			'rotation' => 0,
			'media'    => array( 0, 0, 600, 400 ),
		);
	}
	$pdf_preview_case_data = array(
		'mode'                  => 'crop' === $pdf_preview_scenario ? 'metadata-cropped' : ( in_array( $pdf_preview_scenario, array( 'invalid', 'failed-no-imagick' ), true ) ? 'render-malformed' : 'normal' ),
		'max_pages'             => $pdf_preview_maximum,
		'page_count'            => $pdf_preview_count,
		'pages'                 => $pdf_preview_pages,
		'jpeg'                  => 'rgb-600x400',
		'expected_render_pages' => range( 1, $pdf_preview_count ),
		'witness_path'          => $pdf_preview_root . '/witness.json',
	);
	$pdf_preview_source    = $pdf_preview_root . "/-preview ' \$(literal); source.pdf";
	$pdf_preview_bytes     = json_encode( $pdf_preview_case_data, JSON_THROW_ON_ERROR ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Native JSON transport for a standalone PHP fixture.
	pdf_preview_assert( strlen( $pdf_preview_bytes ) === file_put_contents( $pdf_preview_source, $pdf_preview_bytes ), 'Write the inert synthetic source descriptor.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write only the owned inert source descriptor.
	require_once dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php';
	$pdf_preview_input  = 'missing-file' === $pdf_preview_scenario ? $pdf_preview_root . '/missing-document.pdf' : $pdf_preview_source;
	$pdf_preview_result = free_library_generate_pdf_covers( $pdf_preview_input, 'preview selection', 'minimum' === $pdf_preview_scenario ? 0 : 99 );

	if ( in_array( $pdf_preview_scenario, array( 'no-backend', 'failed-no-imagick', 'missing-file', 'exception' ), true ) ) {
		$pdf_preview_codes = array(
			'no-backend'        => 'imagick_missing',
			'failed-no-imagick' => 'generation_failed',
			'missing-file'      => 'file_not_found',
			'exception'         => 'imagick_error',
		);
		pdf_preview_assert( is_wp_error( $pdf_preview_result ) && $pdf_preview_codes[ $pdf_preview_scenario ] === $pdf_preview_result->get_error_code(), 'Preserve the operation-specific finite error.' );
		pdf_preview_assert( ! str_contains( $pdf_preview_result->get_error_message(), $pdf_preview_root ) && ! str_contains( $pdf_preview_result->get_error_message(), 'synthetic-private-exception' ), 'Private paths and exception details stay out of responses.' );
		pdf_preview_assert( array() === $GLOBALS['pdf_preview_saved'], 'A failed operation retains no uploaded fixture preview.' );
		pdf_preview_assert( ( 'exception' === $pdf_preview_scenario ? 1 : 0 ) === count( $GLOBALS['pdf_preview_deleted'] ), 'Compensate exactly the earlier successful upload.' );
	} else {
		$pdf_preview_expected = 'partial' === $pdf_preview_scenario ? 2 : ( in_array( $pdf_preview_scenario, array( 'single', 'minimum' ), true ) ? 1 : 3 );
		pdf_preview_assert( is_array( $pdf_preview_result ) && count( $pdf_preview_result ) === $pdf_preview_expected, 'Preserve bounded preview count and partial-upload decisions.' );
		foreach ( $pdf_preview_result as $pdf_preview_row ) {
			pdf_preview_assert( array( 'id', 'path', 'url' ) === array_keys( $pdf_preview_row ) && $pdf_preview_row['id'] === $pdf_preview_row['path'], 'Preserve the exact preview response contract.' );
			pdf_preview_assert( str_starts_with( $pdf_preview_row['path'], 'free-library/temp/u17-' ) && 'https://example.invalid/library/' . $pdf_preview_row['path'] === $pdf_preview_row['url'], 'Preserve owner-prefixed references and preview URLs.' );
			$pdf_preview_upload = $GLOBALS['pdf_preview_saved'][ $pdf_preview_row['path'] ];
			pdf_preview_assert( 'image/jpeg' === $pdf_preview_upload['type'], 'Keep the existing upload MIME contract.' );
			if ( $pdf_preview_fallback ) {
				pdf_preview_assert( 'generated-jpeg' === $pdf_preview_upload['bytes'], 'Upload the existing Imagick fallback output.' );
			} else {
				$pdf_preview_dimensions = getimagesizefromstring( $pdf_preview_upload['bytes'] );
				pdf_preview_assert( 600 === $pdf_preview_dimensions[0] && 400 === $pdf_preview_dimensions[1] && IMAGETYPE_JPEG === $pdf_preview_dimensions[2], 'Upload the admitted Poppler JPEG unchanged.' );
			}
		}
		pdf_preview_assert( array() === $GLOBALS['pdf_preview_deleted'], 'Successful and partial previews require no compensation.' );
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only the fake tool's owned argv witness.
	$pdf_preview_witness = file_exists( $pdf_preview_case_data['witness_path'] ) ? json_decode( (string) file_get_contents( $pdf_preview_case_data['witness_path'] ), true, 512, JSON_THROW_ON_ERROR ) : array();
	$pdf_preview_renders = array_values( array_filter( $pdf_preview_witness, static fn( array $row ): bool => 'pdftoppm' === $row['program'] ) );
	if ( 'invalid' === $pdf_preview_scenario ) {
		pdf_preview_assert( 1 === count( $pdf_preview_renders ) && 3 === count( $GLOBALS['pdf_cover_imagick_reads'] ), 'One failed Poppler render selects Imagick for all remaining pages.' );
	} elseif ( $pdf_preview_fallback || 'no-backend' === $pdf_preview_scenario ) {
		pdf_preview_assert( array() === $pdf_preview_renders, 'Unavailable or cropped inputs never reach native rasterization.' );
	}
	foreach ( $pdf_preview_witness as $pdf_preview_command ) {
		pdf_preview_assert( end( $pdf_preview_command['arguments'] ) === $pdf_preview_source, 'The metacharacter path remains one literal native argument.' );
	}
	pdf_preview_assert( file_get_contents( $pdf_preview_source ) === $pdf_preview_bytes, 'Rendering and fallback preserve the source preimage.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Verify only the owned inert source preimage.
	foreach ( $GLOBALS['pdf_preview_system_paths'] as $pdf_preview_system_path ) {
		pdf_preview_assert( ! file_exists( $pdf_preview_system_path ), 'Every helper-owned system JPEG is removed.' );
	}
	echo json_encode( array( 'scenario' => $pdf_preview_scenario ), JSON_THROW_ON_ERROR ) . "\n"; // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Emit the fixed standalone fixture receipt.
} finally {
	foreach ( $GLOBALS['pdf_preview_system_paths'] as $pdf_preview_system_path ) {
		if ( is_file( $pdf_preview_system_path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove only a helper-owned system JPEG recorded by this fixture.
			unlink( $pdf_preview_system_path );
		}
	}
	pdf_preview_cleanup( $pdf_preview_root );
}

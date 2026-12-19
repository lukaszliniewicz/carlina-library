<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- Preserve the requested .test.php filename used by this repository's focused runner.
/**
 * Focused bounded Poppler renderer coverage using static native child fixtures.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

/**
 * Run the fixed child entry used to isolate PHP constants between cases.
 *
 * @param array<int,string> $arguments CLI arguments.
 * @return never
 */
function poppler_renderer_child( array $arguments ): never {
	$binary         = $arguments[2] ?? '@unset';
	$source         = $arguments[3] ?? '';
	$maximum        = isset( $arguments[4] ) ? (int) $arguments[4] : 3;
	$render_timeout = isset( $arguments[5] ) ? (int) $arguments[5] : 2000;
	$operation      = $arguments[6] ?? 'prepare';
	$page_number    = isset( $arguments[7] ) ? (int) $arguments[7] : 1;
	if ( '@unset' !== $binary ) {
		define( 'FREE_LIBRARY_PDFTOPPM_BINARY', '@disabled' === $binary ? false : $binary );
	}
	if ( ! defined( 'ABSPATH' ) ) {
		define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
	}
	require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-poppler-pdf-renderer.php';
	// Keep public preparation on its production default; inject the bounded test deadline only before rendering.
	$renderer = Free_Library_Poppler_PDF_Renderer::prepare( $source, $maximum );
	if ( null === $renderer ) {
		poppler_renderer_output( poppler_renderer_encode_json( array( 'ready' => false ) ) );
		exit( 0 );
	}
	if ( 'prepare' === $operation ) {
		poppler_renderer_output(
			poppler_renderer_encode_json(
				array(
					'ready'      => true,
					'page_count' => $renderer->page_count(),
				)
			)
		);
		exit( 0 );
	}
	$timeout_property = new ReflectionProperty( Free_Library_Poppler_PDF_Renderer::class, 'timeout_ms' );
	$timeout_property->setValue( $renderer, min( 20000, max( 1, $render_timeout ) ) );
	$jpeg = $renderer->render_page( $page_number );
	poppler_renderer_output(
		poppler_renderer_encode_json(
			array(
				'ready'      => true,
				'page_count' => $renderer->page_count(),
				'jpeg'       => is_string( $jpeg ) ? poppler_renderer_encode_base64( $jpeg ) : null,
			)
		)
	);
	exit( 0 );
}

if ( isset( $argv[1] ) && '--invoke' === $argv[1] ) {
	poppler_renderer_child( $argv );
}

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
}
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-poppler-pdf-renderer.php';

/**
 * Number of completed assertions in this focused fixture.
 *
 * @var int
 */
$poppler_renderer_assertions = 0;

/**
 * Encode small standalone child IPC payloads as JSON.
 *
 * @param array<string,mixed> $value Safe synthetic child result.
 * @return string Encoded JSON.
 * @throws JsonException When the fixed result cannot be encoded.
 */
function poppler_renderer_encode_json( array $value ): string {
	return json_encode( $value, JSON_THROW_ON_ERROR ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- This standalone PHP fixture has no WordPress runtime.
}

/**
 * Encode JPEG bytes for the fixture's small child IPC result.
 *
 * @param string $bytes Fixture JPEG bytes.
 * @return string Base64-encoded bytes.
 */
function poppler_renderer_encode_base64( string $bytes ): string {
	return base64_encode( $bytes ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encode fixed JPEG bytes for bounded child-process test transport.
}

/**
 * Emit a bounded CLI fixture result to stdout or stderr.
 *
 * @param string   $message Test-owned CLI output.
 * @param resource $stream Output stream.
 * @return void
 */
function poppler_renderer_output( string $message, $stream = STDOUT ): void {
	fwrite( $stream, $message ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.Security.EscapeOutput.OutputNotEscaped -- Emit only fixed test results or sanitized local assertion details to CLI streams.
}

/**
 * Count a focused fixture assertion and fail when it is not satisfied.
 *
 * @param bool   $condition Assertion result.
 * @param string $message Failure explanation.
 * @return void
 * @throws RuntimeException When the assertion fails.
 */
function poppler_renderer_assert( bool $condition, string $message ): void {
	global $poppler_renderer_assertions;
	++$poppler_renderer_assertions;
	if ( ! $condition ) {
		throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The standalone CLI fixture reports assertion failures only to stderr.
	}
}

/**
 * Print a fixture failure and stop the test process.
 *
 * @param string $message Failure explanation.
 * @return never
 */
function poppler_renderer_fail( string $message ): never {
	poppler_renderer_output( 'FAIL: ' . $message . "\n", STDERR );
	exit( 1 );
}

/**
 * Create a private temporary root owned by this fixture.
 *
 * @return string Owned root path.
 * @throws RuntimeException When the private root cannot be created.
 */
function poppler_renderer_temp_root(): string {
	$path = tempnam( sys_get_temp_dir(), 'fl-poppler-renderer-' );
	poppler_renderer_assert( false !== $path, 'A private temporary path should be available.' );
	poppler_renderer_assert( unlink( $path ), 'The temporary placeholder should be removed.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove only this fixture's tempnam placeholder.
	poppler_renderer_assert( mkdir( $path, 0700 ), 'The private temporary root should be created.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Create only the fixture's private temporary root.
	return $path;
}

/**
 * Remove only the explicitly owned fixture root.
 *
 * @param string $root Owned temporary root.
 * @return void
 */
function poppler_renderer_remove_tree( string $root ): void {
	if ( ! is_dir( $root ) ) {
		return;
	}
	$items = scandir( $root );
	if ( is_array( $items ) ) {
		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$path = $root . '/' . $item;
			if ( is_dir( $path ) && ! is_link( $path ) ) {
				poppler_renderer_remove_tree( $path );
			} else {
				unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove only a file inside the fixture-owned temporary root.
			}
		}
	}
	rmdir( $root ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only this fixture-owned temporary directory.
}

/**
 * Write one synthetic fixture file under an owned temporary root.
 *
 * @param string $path Fixture file path.
 * @param string $contents File contents.
 * @return void
 * @throws RuntimeException When the synthetic file cannot be written.
 */
function poppler_renderer_write( string $path, string $contents ): void {
	poppler_renderer_assert( false !== file_put_contents( $path, $contents ), 'An owned fixture file should be writable.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write only explicit synthetic files under the fixture-owned temporary root.
}

/**
 * Copy static fake tools into one fixture-owned temporary directory.
 *
 * @param string      $root Owned temporary root.
 * @param string      $name Tool directory name.
 * @param bool        $include_info Whether to include the pdfinfo sibling.
 * @param string|null $tool_mode Optional synthetic help behavior.
 * @return array{directory:string,pdftoppm:string,pdfinfo:string} Tool paths.
 * @throws RuntimeException When a static fake tool cannot be copied.
 */
function poppler_renderer_tools( string $root, string $name, bool $include_info = true, ?string $tool_mode = null ): array {
	$directory = $root . '/' . $name;
	poppler_renderer_assert( mkdir( $directory, 0700 ), 'An owned tool directory should be created.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Create only an explicitly owned fake-tool directory.
	$fixture  = __DIR__ . '/fixtures/poppler/fake-poppler.php';
	$pdftoppm = $directory . '/pdftoppm';
	$pdfinfo  = $directory . '/pdfinfo';
	poppler_renderer_assert( copy( $fixture, $pdftoppm ), 'The static fake pdftoppm should be copied.' );
	poppler_renderer_assert( chmod( $pdftoppm, 0700 ), 'The fake pdftoppm should be executable.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Mark only this copied fixture executable.
	if ( $include_info ) {
		poppler_renderer_assert( copy( $fixture, $pdfinfo ), 'The static fake pdfinfo should be copied.' );
		poppler_renderer_assert( chmod( $pdfinfo, 0700 ), 'The fake pdfinfo should be executable.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Mark only this copied fixture executable.
	}
	if ( null !== $tool_mode ) {
		poppler_renderer_write( $directory . '/tool-config.json', poppler_renderer_encode_json( array( 'mode' => $tool_mode ) ) );
	}
	return array(
		'directory' => $directory,
		'pdftoppm'  => $pdftoppm,
		'pdfinfo'   => $pdfinfo,
	);
}

/**
 * Build one predictable synthetic PDF metadata case.
 *
 * @param string $source_path Synthetic input path.
 * @param string $witness_path Owned argv witness path.
 * @param int    $maximum Maximum rows emitted by fake pdfinfo.
 * @param int    $page_count Reported full PDF page count.
 * @return array<string,mixed> Synthetic case data.
 */
function poppler_renderer_case( string $source_path, string $witness_path, int $maximum = 3, int $page_count = 3 ): array {
	$pages      = array();
	$page_limit = min( $maximum, 3 );
	for ( $page_number = 1; $page_number <= $page_limit; ++$page_number ) {
		$pages[ $page_number ] = array(
			'rotation' => 0,
			'media'    => array( 0, 0, 600, 400 ),
			'crop'     => array( 0, 0, 600, 400 ),
		);
	}
	return array(
		'mode'                 => 'normal',
		'max_pages'            => $maximum,
		'page_count'           => $page_count,
		'pages'                => $pages,
		'witness_path'         => $witness_path,
		'expected_render_page' => 1,
		'jpeg'                 => 'rgb-600x400',
	);
}

/**
 * Run one bounded direct PHP child and return its small stdout/stderr envelope.
 *
 * @param array<int,string>         $command Exact executable argument vector.
 * @param array<string,string>|null $environment Optional child environment.
 * @return array{exit_code:int,stdout:string,stderr:string}
 * @throws RuntimeException When the owned child fails, exceeds limits, or does not exit.
 */
function poppler_renderer_run_child( array $command, ?array $environment = null ): array {
	$descriptors     = array(
		0 => array( 'file', '/dev/null', 'r' ),
		1 => array( 'pipe', 'w' ),
		2 => array( 'pipe', 'w' ),
	);
	$pipes           = array();
	$process         = false;
	$streams         = array();
	$stdout          = '';
	$stderr          = '';
	$exit_code       = null;
	$finished        = false;
	$failed          = false;
	$failure_reason  = 'unclassified';
	$restore_handler = false;
	try {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Silence native child warnings and assert their bounded stream results instead.
		set_error_handler(
			static function (): bool {
				return true;
			}
		);
		$restore_handler = true;
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- Static bounded PHP child, direct argv only, and fixture-owned private paths.
		$process = proc_open( $command, $descriptors, $pipes, __DIR__, $environment, array( 'bypass_shell' => true ) );
		if ( ! is_resource( $process ) || ! isset( $pipes[1], $pipes[2] ) ) {
			$failed         = true;
			$failure_reason = 'spawn';
		} else {
			$streams = array(
				1 => $pipes[1],
				2 => $pipes[2],
			);
			foreach ( $streams as $stream ) {
				if ( ! stream_set_blocking( $stream, false ) ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_stream_set_blocking -- Drain only the fixture's bounded child pipes.
					$failed         = true;
					$failure_reason = 'nonblocking';
					break;
				}
			}
		}
		$deadline = hrtime( true ) + 10000000000;
		while ( ! $failed && ( null === $exit_code || array() !== $streams ) ) {
			if ( null === $exit_code ) {
				$status = proc_get_status( $process ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_get_status -- Poll only this fixture's direct PHP child.
				if ( ! is_array( $status ) || ! isset( $status['running'] ) || ! is_bool( $status['running'] ) ) {
					$failed         = true;
					$failure_reason = 'status';
					break;
				}
				if ( ! $status['running'] ) {
					$exit_code = is_int( $status['exitcode'] ?? null ) ? $status['exitcode'] : -1;
				}
			}
			$now = hrtime( true );
			if ( ! is_int( $now ) || $now >= $deadline ) {
				$failed         = true;
				$failure_reason = 'deadline';
				break;
			}
			if ( array() === $streams ) {
				usleep( 10000 );
				continue;
			}
			$read     = array_values( $streams );
			$write    = array();
			$except   = array();
			$selected = stream_select( $read, $write, $except, 0, 100000 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_stream_select -- Select both bounded fixture output pipes concurrently.
			if ( false === $selected ) {
				$failed         = true;
				$failure_reason = 'select';
				break;
			}
			foreach ( array_keys( $streams ) as $stream_id ) {
				$stream = $streams[ $stream_id ];
				if ( 0 === $selected || ! in_array( $stream, $read, true ) ) {
					if ( feof( $stream ) ) {
						fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close only a bounded fixture child pipe.
						unset( $streams[ $stream_id ], $pipes[ $stream_id ] );
					}
					continue;
				}
				while ( true ) {
					$buffer = fread( $stream, 8192 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Drain only the bounded fixture child pipe.
					if ( false === $buffer ) {
						$failed         = true;
						$failure_reason = 'read';
						break 2;
					}
					if ( 1 === $stream_id ) {
						$stdout .= $buffer;
					} else {
						$stderr .= $buffer;
					}
					if ( strlen( $stdout ) > 16777216 || strlen( $stderr ) > 262144 ) {
						$failed         = true;
						$failure_reason = 'quota';
						break 2;
					}
					if ( feof( $stream ) ) {
						fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close only a bounded fixture child pipe.
						unset( $streams[ $stream_id ], $pipes[ $stream_id ] );
						break;
					}
					if ( '' === $buffer ) {
						break;
					}
				}
			}
		}
		if ( null !== $exit_code && array() === $streams && ! $failed ) {
			$finished = true;
		} else {
			$failed         = true;
			$failure_reason = 'not-finished';
		}
	} catch ( Throwable $throwable ) {
		$failed         = true;
		$failure_reason = 'throwable-' . $throwable::class . '-' . strtok( $throwable->getMessage(), ':' );
	} finally {
		if ( is_resource( $process ) ) {
			if ( ! $finished ) {
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_terminate -- Stop only this fixture's direct PHP child.
				proc_terminate( $process, 15 );
				usleep( 20000 );
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_terminate -- Escalate only the remaining fixture child.
				proc_terminate( $process, 9 );
			}
			foreach ( $pipes as $pipe ) {
				if ( is_resource( $pipe ) ) {
					fclose( $pipe ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close only this fixture's child output pipe.
				}
			}
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_close -- Reap only this fixture's direct PHP child.
			$closed = proc_close( $process );
			if ( null === $exit_code && is_int( $closed ) && $closed >= 0 ) {
				$exit_code = $closed;
			}
		}
		if ( $restore_handler ) {
			restore_error_handler();
		}
	}
	if ( $failed || ! is_int( $exit_code ) ) {
		throw new RuntimeException( 'A bounded fixture child failed or exceeded its local deadline: ' . $failure_reason . '.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This standalone CLI fixture prints failures only to stderr.
	}
	return array(
		'exit_code' => $exit_code,
		'stdout'    => $stdout,
		'stderr'    => $stderr,
	);
}

/**
 * Invoke one renderer case in an isolated PHP child.
 *
 * @param string $binary Configured tool path, @unset, or @disabled.
 * @param string $source Synthetic input path.
 * @param int    $maximum Requested page ceiling.
 * @param int    $render_timeout Bounded deadline injected only for render operations; preparation uses its public default.
 * @param string $operation prepare or render.
 * @param int    $page Render page number.
 * @return array<string,mixed> Parsed child JSON result.
 * @throws RuntimeException When the child protocol or stderr assertion fails.
 */
function poppler_renderer_invoke( string $binary, string $source, int $maximum = 3, int $render_timeout = 1500, string $operation = 'prepare', int $page = 1 ): array {
	$result = poppler_renderer_run_child( array( PHP_BINARY, __FILE__, '--invoke', $binary, $source, (string) $maximum, (string) $render_timeout, $operation, (string) $page ) );
	poppler_renderer_assert( 0 === $result['exit_code'], 'The static renderer child should exit cleanly.' );
	$diagnostic = trim( str_replace( dirname( $source ), '<owned>', $result['stderr'] ) );
	poppler_renderer_assert( '' === $result['stderr'], 'The renderer must not emit diagnostics or process stderr: ' . substr( $diagnostic, 0, 160 ) );
	$decoded = json_decode( $result['stdout'], true );
	poppler_renderer_assert( is_array( $decoded ), 'The renderer child should return bounded JSON.' );
	return $decoded;
}

/**
 * Fetch a static embedded JPEG through the fake executable's fixture mode.
 *
 * @param string $name Finite embedded JPEG fixture key.
 * @return string Exact embedded image bytes.
 * @throws RuntimeException When the bounded child fails.
 */
function poppler_renderer_fixture_jpeg( string $name ): string {
	$fixture = __DIR__ . '/fixtures/poppler/fake-poppler.php';
	$result  = poppler_renderer_run_child( array( PHP_BINARY, $fixture, '--fixture-jpeg', $name ) );
	poppler_renderer_assert( 0 === $result['exit_code'] && '' === $result['stderr'], 'The static JPEG fixture should decode quietly.' );
	return $result['stdout'];
}

/**
 * Write one static synthetic case consumed by fake Poppler.
 *
 * @param string              $source Synthetic input path.
 * @param array<string,mixed> $case_data Synthetic case data.
 * @return void
 * @throws JsonException When the fixture case cannot be encoded.
 * @throws RuntimeException When the case file cannot be written.
 */
function poppler_renderer_write_case( string $source, array $case_data ): void {
	$case_json = json_encode( $case_data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Encode only synthetic fixture data without loading WordPress.
	poppler_renderer_write( $source, $case_json );
}

/**
 * Confirm every fake Poppler child recorded in the owned PID witness has exited.
 *
 * @param string $path Owned PID witness file.
 * @return void
 * @throws RuntimeException When a fake child remains alive.
 */
function poppler_renderer_assert_reaped_pids( string $path ): void {
	if ( ! file_exists( $path ) || ! function_exists( 'posix_kill' ) ) {
		return;
	}
	$contents = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only the PID witness owned by this test.
	poppler_renderer_assert( is_string( $contents ), 'The owned PID witness should be readable.' );
	foreach ( preg_split( '/\s+/', trim( $contents ) ) as $pid_text ) {
		if ( '' === $pid_text ) {
			continue;
		}
		$pid = filter_var( $pid_text, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		poppler_renderer_assert( is_int( $pid ), 'The fake tool should record a positive child PID.' );
		poppler_renderer_assert( ! posix_kill( $pid, 0 ), 'Every fake Poppler child should have been reaped.' );
	}
}

$owned_root   = null;
$test_failure = null;
try {
	$owned_root = poppler_renderer_temp_root();
	$tools      = poppler_renderer_tools( $owned_root, 'fake tool directory' );
	$source     = $owned_root . "/literal 'quote' \$dollar;semi.pdf";
	$witness    = $owned_root . '/argv-witness.json';
	$case       = poppler_renderer_case( $source, $witness, 3, 5 );
	poppler_renderer_write_case( $source, $case );

	$prepared = poppler_renderer_invoke( $tools['pdftoppm'], $source, 5, 1500 );
	poppler_renderer_assert( true === ( $prepared['ready'] ?? null ), 'A compatible fake tool pair and valid geometry should prepare.' );
	poppler_renderer_assert( 3 === ( $prepared['page_count'] ?? null ), 'max_pages should clamp to three even when five were requested.' );
	$open_basedir  = dirname( __DIR__ ) . PATH_SEPARATOR . $owned_root;
	$basedir_probe = poppler_renderer_run_child(
		array(
			PHP_BINARY,
			'-d',
			'error_reporting=E_ALL',
			'-d',
			'display_errors=1',
			'-d',
			'open_basedir=' . $open_basedir,
			__FILE__,
			'--invoke',
			'/usr/bin/pdftoppm',
			$source,
			'3',
			'1500',
			'prepare',
			'1',
		)
	);
	poppler_renderer_assert( 0 === $basedir_probe['exit_code'], 'The restricted-open_basedir child should exit cleanly.' );
	poppler_renderer_assert( '' === $basedir_probe['stderr'], 'Inaccessible tool paths should not emit warnings to stderr.' );
	poppler_renderer_assert( poppler_renderer_encode_json( array( 'ready' => false ) ) === $basedir_probe['stdout'], 'An explicit tool outside open_basedir should return exactly the unavailable result.' );

	$expected_400 = poppler_renderer_fixture_jpeg( 'rgb-600x400' );
	for ( $page_number = 1; $page_number <= 3; ++$page_number ) {
		$case['expected_render_page'] = $page_number;
		$case['jpeg']                 = 'rgb-600x400';
		poppler_renderer_write_case( $source, $case );
		$rendered = poppler_renderer_invoke( $tools['pdftoppm'], $source, 5, 1500, 'render', $page_number );
		poppler_renderer_assert( true === ( $rendered['ready'] ?? null ), 'Each admitted page should render.' );
		poppler_renderer_assert( 3 === ( $rendered['page_count'] ?? null ), 'Rendering should retain the admitted page count.' );
		poppler_renderer_assert( poppler_renderer_encode_base64( $expected_400 ) === ( $rendered['jpeg'] ?? null ), 'Successful rendering should return the exact fake JPEG bytes.' );
	}
	$multi_page_case = $case;
	unset( $multi_page_case['expected_render_page'] );
	$multi_page_case['expected_render_pages'] = array( 1, 2, 3 );
	for ( $page_number = 1; $page_number <= 3; ++$page_number ) {
		poppler_renderer_write_case( $source, $multi_page_case );
		$multi_page_render = poppler_renderer_invoke( $tools['pdftoppm'], $source, 5, 1500, 'render', $page_number );
		poppler_renderer_assert( true === ( $multi_page_render['ready'] ?? null ) && poppler_renderer_encode_base64( $expected_400 ) === ( $multi_page_render['jpeg'] ?? null ), 'An explicit page list should allow those page tokens while the fake still checks the full argv.' );
	}
	$case['expected_render_page'] = 1;
	poppler_renderer_write_case( $source, $case );
	$invalid_page = poppler_renderer_invoke( $tools['pdftoppm'], $source, 5, 1500, 'render', 0 );
	poppler_renderer_assert( null === ( $invalid_page['jpeg'] ?? null ), 'Pages outside the admitted one-based range should be refused.' );

	$witness_contents = file_get_contents( $witness ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only the argv witness owned by this test.
	$witness_rows     = false === $witness_contents ? null : json_decode( $witness_contents, true );
	poppler_renderer_assert( is_array( $witness_rows ), 'The fake tools should record the actual fixed argument vectors.' );
	$real_source     = realpath( $source );
	$expected_info   = array( '-f', '1', '-l', '3', '-box', $real_source );
	$expected_render = array( '-f', '3', '-l', '3', '-singlefile', '-scale-dimension-before-rotation', '-r', '300', '-scale-to-x', '600', '-scale-to-y', '-1', '-jpeg', '-jpegopt', 'quality=85', $real_source );
	$info_seen       = false;
	$render_seen     = false;
	foreach ( $witness_rows as $row ) {
		if ( 'pdfinfo' === ( $row['program'] ?? null ) && ( $row['arguments'] ?? null ) === $expected_info ) {
			$info_seen = true;
		}
		if ( 'pdftoppm' === ( $row['program'] ?? null ) && ( $row['arguments'] ?? null ) === $expected_render ) {
			$render_seen = true;
		}
	}
	poppler_renderer_assert( $info_seen, 'pdfinfo must receive exact fixed tokens and the literal metacharacter source path.' );
	poppler_renderer_assert( $render_seen, 'pdftoppm must receive exact fixed tokens and the literal metacharacter source path.' );

	$rotated_source                  = $owned_root . '/rotated.pdf';
	$rotated                         = poppler_renderer_case( $rotated_source, $owned_root . '/rotated-witness.json', 1, 1 );
	$rotated['pages'][1]             = array(
		'rotation' => 90,
		'media'    => array( 0, 0, 400, 800 ),
		'crop'     => array( 0, 0, 400, 800 ),
	);
	$rotated['expected_render_page'] = 1;
	$rotated['jpeg']                 = 'rgb-600x300';
	poppler_renderer_write_case( $rotated_source, $rotated );
	$rotated_result = poppler_renderer_invoke( $tools['pdftoppm'], $rotated_source, 1, 1500, 'render', 1 );
	$expected_300   = poppler_renderer_fixture_jpeg( 'rgb-600x300' );
	poppler_renderer_assert( true === ( $rotated_result['ready'] ?? null ) && poppler_renderer_encode_base64( $expected_300 ) === ( $rotated_result['jpeg'] ?? null ), 'A 90-degree page should use swapped MediaBox dimensions for its expected JPEG height.' );

	$unpadded_source       = $owned_root . '/unpadded-metadata.pdf';
	$unpadded_case         = poppler_renderer_case( $unpadded_source, $owned_root . '/unpadded-metadata-witness.json', 1, 1 );
	$unpadded_case['mode'] = 'metadata-unpadded';
	poppler_renderer_write_case( $unpadded_source, $unpadded_case );
	$unpadded_prepared = poppler_renderer_invoke( $tools['pdftoppm'], $unpadded_source, 1, 1500 );
	poppler_renderer_assert( true === ( $unpadded_prepared['ready'] ?? null ) && 1 === ( $unpadded_prepared['page_count'] ?? null ), 'Single-space numbered metadata rows should remain accepted.' );

	foreach ( array( 'metadata-incomplete', 'metadata-duplicate', 'metadata-cropped', 'metadata-bad-rotation', 'metadata-extreme-ratio', 'metadata-invalid-number', 'info-nonzero' ) as $metadata_mode ) {
		$bad_source       = $owned_root . '/' . $metadata_mode . '.pdf';
		$bad_case         = poppler_renderer_case( $bad_source, $owned_root . '/' . $metadata_mode . '-witness.json', 2, 2 );
		$bad_case['mode'] = $metadata_mode;
		poppler_renderer_write_case( $bad_source, $bad_case );
		$bad = poppler_renderer_invoke( $tools['pdftoppm'], $bad_source, 2, 1500 );
		poppler_renderer_assert( false === ( $bad['ready'] ?? null ), 'Unsupported or malformed metadata should return unavailable: ' . $metadata_mode );
	}

	$disabled = poppler_renderer_invoke( '@disabled', $source );
	poppler_renderer_assert( false === ( $disabled['ready'] ?? null ), 'The explicit false server constant should disable Poppler.' );
	$invalid_explicit = poppler_renderer_invoke( 'relative/pdftoppm', $source );
	poppler_renderer_assert( false === ( $invalid_explicit['ready'] ?? null ), 'Invalid explicit configuration must fail without autodiscovery.' );

	$missing_sibling = poppler_renderer_tools( $owned_root, 'missing sibling', false );
	$missing_source  = $owned_root . '/missing-sibling.pdf';
	$missing_case    = poppler_renderer_case( $missing_source, $owned_root . '/missing-sibling-witness.json', 1, 1 );
	poppler_renderer_write_case( $missing_source, $missing_case );
	$missing = poppler_renderer_invoke( $missing_sibling['pdftoppm'], $missing_source, 1, 1500 );
	poppler_renderer_assert( false === ( $missing['ready'] ?? null ), 'A candidate without an executable pdfinfo sibling must be rejected.' );

	foreach ( array( 'help-missing-option', 'help-nonzero' ) as $help_mode ) {
		$unready_tools = poppler_renderer_tools( $owned_root, $help_mode, true, $help_mode );
		$unready       = poppler_renderer_invoke( $unready_tools['pdftoppm'], $source, 3, 1500 );
		poppler_renderer_assert( false === ( $unready['ready'] ?? null ), 'An unready pdftoppm help response must be rejected: ' . $help_mode );
	}

	foreach ( array( 'render-nonzero', 'render-truncated', 'render-malformed', 'render-deadline', 'stdout-quota', 'stderr-quota', 'simultaneous-drain' ) as $failure_mode ) {
		$failure_source                       = $owned_root . '/' . $failure_mode . '.pdf';
		$failure_witness                      = $owned_root . '/' . $failure_mode . '-witness.json';
		$failure_case                         = poppler_renderer_case( $failure_source, $failure_witness, 1, 1 );
		$failure_case['mode']                 = $failure_mode;
		$failure_case['expected_render_page'] = 1;
		poppler_renderer_write_case( $failure_source, $failure_case );
		$render_timeout   = 'render-deadline' === $failure_mode ? 150 : 1500;
		$failure          = poppler_renderer_invoke( $tools['pdftoppm'], $failure_source, 1, $render_timeout, 'render', 1 );
		$failure_programs = array();
		if ( file_exists( $failure_witness ) ) {
			$witness_contents = file_get_contents( $failure_witness ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only this fixture's owned fake-tool witness.
			if ( is_string( $witness_contents ) ) {
				$witness_rows = json_decode( $witness_contents, true );
				if ( is_array( $witness_rows ) ) {
					foreach ( $witness_rows as $witness_row ) {
						if ( is_array( $witness_row ) && is_string( $witness_row['program'] ?? null ) && in_array( $witness_row['program'], array( 'pdfinfo', 'pdftoppm' ), true ) ) {
							$failure_programs[ $witness_row['program'] ] = $witness_row['program'];
						}
					}
				}
			}
		}
		$failure_diagnostic = array(
			'ready'         => $failure['ready'] ?? null,
			'page_count'    => $failure['page_count'] ?? null,
			'jpeg_type'     => get_debug_type( $failure['jpeg'] ?? null ),
			'fake_programs' => array_values( $failure_programs ),
		);
		poppler_renderer_assert( true === ( $failure['ready'] ?? null ) && null === ( $failure['jpeg'] ?? null ), 'The renderer must refuse output for failure mode: ' . $failure_mode . ' diagnostic=' . poppler_renderer_encode_json( $failure_diagnostic ) );
	}
	$warning_source                       = $owned_root . '/render-warning.pdf';
	$warning_case                         = poppler_renderer_case( $warning_source, $owned_root . '/render-warning-witness.json', 1, 1 );
	$warning_case['mode']                 = 'render-warning';
	$warning_case['expected_render_page'] = 1;
	poppler_renderer_write_case( $warning_source, $warning_case );
	$warning_result = poppler_renderer_invoke( $tools['pdftoppm'], $warning_source, 1, 1500, 'render', 1 );
	poppler_renderer_assert( true === ( $warning_result['ready'] ?? null ) && poppler_renderer_encode_base64( $expected_400 ) === ( $warning_result['jpeg'] ?? null ), 'A bounded stderr warning should be discarded while valid image bytes are returned.' );

	$wrong_size_source                       = $owned_root . '/wrong-size.pdf';
	$wrong_size_case                         = poppler_renderer_case( $wrong_size_source, $owned_root . '/wrong-size-witness.json', 1, 1 );
	$wrong_size_case['jpeg']                 = 'rgb-600x300';
	$wrong_size_case['expected_render_page'] = 1;
	poppler_renderer_write_case( $wrong_size_source, $wrong_size_case );
	$wrong_size = poppler_renderer_invoke( $tools['pdftoppm'], $wrong_size_source, 1, 1500, 'render', 1 );
	poppler_renderer_assert( true === ( $wrong_size['ready'] ?? null ) && null === ( $wrong_size['jpeg'] ?? null ), 'A structurally valid JPEG with the wrong height must be refused.' );

	$gray_source                       = $owned_root . '/gray.pdf';
	$gray_case                         = poppler_renderer_case( $gray_source, $owned_root . '/gray-witness.json', 1, 1 );
	$gray_case['jpeg']                 = 'gray-600x400';
	$gray_case['expected_render_page'] = 1;
	poppler_renderer_write_case( $gray_source, $gray_case );
	$gray = poppler_renderer_invoke( $tools['pdftoppm'], $gray_source, 1, 1500, 'render', 1 );
	poppler_renderer_assert( true === ( $gray['ready'] ?? null ) && null === ( $gray['jpeg'] ?? null ), 'A grayscale JPEG must be refused because output must be RGB.' );

	$exit_source       = $owned_root . '/first-exit.pdf';
	$exit_case         = poppler_renderer_case( $exit_source, $owned_root . '/first-exit-witness.json', 1, 1 );
	$exit_case['mode'] = 'info-nonzero';
	poppler_renderer_write_case( $exit_source, $exit_case );
	$receipt = Free_Library_Bounded_Native_Command::run( array( $tools['pdfinfo'], '-f', '1', '-l', '1', '-box', realpath( $exit_source ) ), 1500, 65536, 65536 );
	poppler_renderer_assert( is_array( $receipt ) && 23 === ( $receipt['exit_code'] ?? null ), 'The first terminal exit code must survive a later proc_close result of -1.' );
	$literal_argument = 'cover argv with spaces, "quotes"; $(printf shell-marker)';
	$literal_result   = Free_Library_Bounded_Native_Command::run(
		array( PHP_BINARY, '-r', 'fwrite(STDOUT, $argv[1]);', $literal_argument ),
		1500,
		65536,
		65536
	);
	poppler_renderer_assert(
		is_array( $literal_result ) && 0 === $literal_result['exit_code'] && $literal_argument === $literal_result['stdout'],
		'Native argv values containing shell metacharacters must reach the child unchanged.'
	);

	$safe_argv             = array( PHP_BINARY, '-r', 'exit(0);' );
	$invalid_command_cases = array(
		'empty argv'          => array( array(), 1500, 65536, 65536 ),
		'associative argv'    => array(
			array(
				0 => PHP_BINARY,
				2 => '-r',
			),
			1500,
			65536,
			65536,
		),
		'integer argv value'  => array( array( PHP_BINARY, 7 ), 1500, 65536, 65536 ),
		'NUL argv value'      => array( array( PHP_BINARY, "-r\0", 'exit(0);' ), 1500, 65536, 65536 ),
		'empty program'       => array( array( '', '-r', 'exit(0);' ), 1500, 65536, 65536 ),
		'timeout below bound' => array( $safe_argv, 0, 65536, 65536 ),
		'timeout above bound' => array( $safe_argv, 20001, 65536, 65536 ),
		'stderr below bound'  => array( $safe_argv, 1500, 0, 65536 ),
		'stderr above bound'  => array( $safe_argv, 1500, 65537, 65536 ),
		'stdout below bound'  => array( $safe_argv, 1500, 65536, 0 ),
		'stdout above bound'  => array( $safe_argv, 1500, 65536, 8388609 ),
	);
	foreach ( $invalid_command_cases as $case_name => $arguments ) {
		$invalid_result = Free_Library_Bounded_Native_Command::run( $arguments[0], $arguments[1], $arguments[2], $arguments[3] );
		poppler_renderer_assert( null === $invalid_result, 'Invalid native command admission must return null: ' . $case_name );
	}
	$environment_probe_code      = '$marker = getenv("FL_BOUNDED_PROBE_MARKER"); echo ( "fixed-marker" === $marker ? "1" : "0" ), ( false === getenv("HOME") ? "1" : "0" ), ( "C" === getenv("LANG") ? "1" : "0" ), ( "C" === getenv("LC_ALL") ? "1" : "0" );';
	$explicit_environment        = array(
		'PATH'                    => '/usr/bin:/bin',
		'FL_BOUNDED_PROBE_MARKER' => 'fixed-marker',
		'FL_BOUNDED_EMPTY_VALUE'  => '',
	);
	$explicit_environment_result = Free_Library_Bounded_Native_Command::run(
		array( PHP_BINARY, '-r', $environment_probe_code ),
		1500,
		65536,
		1024,
		$explicit_environment
	);
	poppler_renderer_assert(
		is_array( $explicit_environment_result ) && 0 === $explicit_environment_result['exit_code'] && '1111' === $explicit_environment_result['stdout'] && '' === $explicit_environment_result['stderr'],
		'An explicit complete child environment should preserve its marker, omit HOME, allow an empty value, and force C locales.'
	);

	$empty_environment_result = Free_Library_Bounded_Native_Command::run(
		array( PHP_BINARY, '-r', 'echo ( false === getenv("PATH") ? "1" : "0" );' ),
		1500,
		65536,
		1024,
		array()
	);
	poppler_renderer_assert(
		is_array( $empty_environment_result ) && 0 === $empty_environment_result['exit_code'] && '1' === $empty_environment_result['stdout'],
		'An explicit empty environment should remain empty apart from the forced locale entries.'
	);

	$invalid_environment_cases = array(
		'integer key'   => array( 1 => 'fixed' ),
		'empty key'     => array( '' => 'fixed' ),
		'equals key'    => array( 'BAD=KEY' => 'fixed' ),
		'NUL key'       => array( "BAD\0KEY" => 'fixed' ),
		'integer value' => array( 'FL_BOUNDED_BAD_VALUE' => 7 ),
		'NUL value'     => array( 'FL_BOUNDED_BAD_VALUE' => "bad\0value" ),
	);
	foreach ( $invalid_environment_cases as $case_name => $environment ) {
		$invalid_environment_result = Free_Library_Bounded_Native_Command::run( $safe_argv, 1500, 65536, 1024, $environment );
		poppler_renderer_assert( null === $invalid_environment_result, 'Invalid explicit environment admission must return null: ' . $case_name );
	}

	$nested_probe_code   = 'define("ABSPATH", "/"); require dirname(getcwd()) . "/free-library/includes/services/class-free-library-bounded-native-command.php";'
		. '$command = array( PHP_BINARY, "-r", "fwrite(STDOUT, chr(102) . chr(105) . chr(120) . chr(101) . chr(100));" );'
		. '$explicit = Free_Library_Bounded_Native_Command::run( $command, 1500, 65536, 1024, array( "PATH" => "/usr/bin:/bin" ) );'
		. '$inherited = Free_Library_Bounded_Native_Command::run( $command, 1500, 65536, 1024, null );'
		. 'echo ( ! function_exists( "getenv" ) && is_array( $explicit ) && 0 === $explicit["exit_code"] && "fixed" === $explicit["stdout"] && null === $inherited ? "11" : "00" );';
	$nested_probe_result = poppler_renderer_run_child( array( PHP_BINARY, '-d', 'disable_functions=getenv', '-r', $nested_probe_code ) );
	poppler_renderer_assert(
		0 === $nested_probe_result['exit_code'] && '' === $nested_probe_result['stderr'] && '11' === $nested_probe_result['stdout'],
		'An explicit environment should run without getenv while inherited environment admission fails closed.'
	);

	if ( 'Linux' === PHP_OS_FAMILY && function_exists( 'posix_kill' ) && defined( 'SIGSTOP' ) ) {
		$kill_source                       = $owned_root . '/kill-escalation.pdf';
		$kill_pid_file                     = $owned_root . '/stopped-child.pid';
		$kill_case                         = poppler_renderer_case( $kill_source, $owned_root . '/kill-witness.json', 1, 1 );
		$kill_case['mode']                 = 'render-kill-escalation';
		$kill_case['expected_render_page'] = 1;
		$kill_case['pid_path']             = $kill_pid_file;
		poppler_renderer_write_case( $kill_source, $kill_case );
		$killed = poppler_renderer_invoke( $tools['pdftoppm'], $kill_source, 1, 200, 'render', 1 );
		poppler_renderer_assert( true === ( $killed['ready'] ?? null ) && null === ( $killed['jpeg'] ?? null ), 'A stopped direct child should be terminated and produce no image.' );
		$pid_text = file_exists( $kill_pid_file ) ? file_get_contents( $kill_pid_file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only this test-owned child PID witness.
		$pid      = false === $pid_text ? false : filter_var( $pid_text, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		poppler_renderer_assert( is_int( $pid ) && ! posix_kill( $pid, 0 ), 'The KILL escalation child should be gone after the adapter reaps it.' );
	} else {
		poppler_renderer_output( "SKIP: SIGSTOP KILL-escalation case is unsupported on this host.\n" );
	}

	poppler_renderer_assert_reaped_pids( $tools['directory'] . '/pids.log' );
	poppler_renderer_assert( false === file_exists( $owned_root . '/unexpected-render-output.jpg' ), 'The adapter must not create derivative files or output roots.' );
	define( 'FREE_LIBRARY_PDFTOPPM_BINARY', $tools['pdftoppm'] );
	$sentinel_warnings = array();
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Capture only the deliberate warnings used to verify restoration.
	set_error_handler(
		static function ( int $severity, string $message ) use ( &$sentinel_warnings ): bool {
			$sentinel_warnings[] = $message;
			return true;
		}
	);
	try {
		$handler_success = Free_Library_Poppler_PDF_Renderer::prepare( $source );
		poppler_renderer_assert( $handler_success instanceof Free_Library_Poppler_PDF_Renderer, 'Preparation should succeed with the already-admitted fake tools.' );
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_trigger_error -- Emit an explicit sentinel after successful preparation.
		trigger_error( 'poppler-renderer-prepare-success-sentinel', E_USER_WARNING );

		$missing_handler_source = $owned_root . '/missing-handler-source.pdf';
		$handler_failure        = Free_Library_Poppler_PDF_Renderer::prepare( $missing_handler_source );
		poppler_renderer_assert( null === $handler_failure, 'Preparation should return null for the missing owned source.' );
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_trigger_error -- Emit an explicit sentinel after early-null preparation.
		trigger_error( 'poppler-renderer-prepare-null-sentinel', E_USER_WARNING );

		poppler_renderer_assert( array( 'poppler-renderer-prepare-success-sentinel', 'poppler-renderer-prepare-null-sentinel' ) === $sentinel_warnings, 'Only the two explicit sentinel warnings should reach the restored handler.' );
	} finally {
		restore_error_handler();
	}
} catch ( Throwable $throwable ) {
	$test_failure = $throwable;
} finally {
	if ( is_string( $owned_root ) && file_exists( $owned_root ) ) {
		poppler_renderer_remove_tree( $owned_root );
	}
}

if ( is_string( $owned_root ) && file_exists( $owned_root ) ) {
	$test_failure = new RuntimeException( 'The explicitly owned fixture tree should be removed after the test.' );
}
if ( $test_failure instanceof Throwable ) {
	poppler_renderer_fail( $test_failure->getMessage() );
}

global $poppler_renderer_assertions;
poppler_renderer_output( 'PASS: Poppler PDF renderer (' . $poppler_renderer_assertions . " assertions).\n" );

#!/usr/bin/env php
<?php
/**
 * Static fake Poppler executable used by poppler-pdf-renderer.test.php.
 *
 * The fixture accepts only the fixed argument forms exercised by the adapter.
 * Its JSON input contains synthetic case data; it never evaluates input code.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

const FAKE_RGB_600X400_JPEG  = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDACgcHiMeGSgjISMtKygwPGRBPDc3PHtYXUlkkYCZlo+AjIqgtObDoKrarYqMyP/L2u71////m8H////6/+b9//j/2wBDASstLTw1PHZBQXb4pYyl+Pj4+Pj4+Pj4+Pj4+Pj4+Pj4+Pj4+Pj4+Pj4+Pj4+Pj4+Pj4+Pj4+Pj4+Pj4+Pj4+Pj/wAARCAGQAlgDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAP/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/8QAFQEBAQAAAAAAAAAAAAAAAAAAAAP/xAAUEQEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIRAxEAPwCACyIAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAD//Z';
const FAKE_RGB_600X300_JPEG  = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwhMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAARCAEsAlgDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAb/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/8QAFgEBAQEAAAAAAAAAAAAAAAAAAAMG/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAwDAQACEQMRAD8AlgF2qAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAf/9k=';
const FAKE_GRAY_600X400_JPEG = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDACgcHiMeGSgjISMtKygwPGRBPDc3PHtYXUlkkYCZlo+AjIqgtObDoKrarYqMyP/L2u71////m8H////6/+b9//j/wAALCAGQAlgBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAAAP/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA//2Q==';

/**
 * Stop when the test supplies an unsupported command shape.
 *
 * @return never
 */
function fake_poppler_fail(): never {
	exit( 91 );
}

/**
 * Write bytes to the selected native child stream.
 *
 * @param resource $stream Child stdout or stderr.
 * @param string   $bytes Synthetic metadata or image bytes.
 * @return void
 */
function fake_poppler_output( $stream, string $bytes ): void {
	fwrite( $stream, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.Security.EscapeOutput.OutputNotEscaped -- Emit only synthetic child protocol bytes to the test-owned native pipe.
}

/**
 * Decode one fixed embedded JPEG fixture.
 *
 * @param string $encoded Embedded base64 fixture.
 * @return string Decoded fixture bytes.
 */
function fake_poppler_decode_jpeg( string $encoded ): string {
	$decoded = base64_decode( $encoded, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode static JPEG bytes embedded for image validation tests.
	return is_string( $decoded ) ? $decoded : '';
}

/**
 * Record this short-lived fake executable process for reaping assertions.
 *
 * @return void
 */
function fake_poppler_record_pid(): void {
	$path   = __DIR__ . '/pids.log';
	$handle = fopen( $path, 'ab' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Append only a PID witness inside the fixture-owned temporary directory.
	if ( false !== $handle ) {
		fwrite( $handle, (string) getmypid() . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write only a PID witness inside the fixture-owned temporary directory.
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the fixture-owned PID witness file.
	}
}

/**
 * Read one JSON object describing a synthetic Poppler input.
 *
 * @param string $path Synthetic PDF JSON path.
 * @return array<string,mixed> Valid synthetic case.
 */
function fake_poppler_load_case( string $path ): array {
	$contents = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only this synthetic fixture input file.
	if ( false === $contents ) {
		fake_poppler_fail();
	}
	$value = json_decode( $contents, true );
	if ( ! is_array( $value ) ) {
		fake_poppler_fail();
	}
	return $value;
}

/**
 * Append the exact argv received by this fake process to its owned witness.
 *
 * @param array<string,mixed> $case_data Synthetic source case.
 * @param array<int,string>   $arguments Received arguments excluding argv[0].
 * @param string              $program Program basename.
 * @return void
 */
function fake_poppler_record_arguments( array $case_data, array $arguments, string $program ): void {
	$witness_path = $case_data['witness_path'] ?? null;
	if ( ! is_string( $witness_path ) ) {
		return;
	}
	$existing = file_exists( $witness_path ) ? file_get_contents( $witness_path ) : '[]'; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only this owned argv witness file.
	$rows     = false === $existing ? null : json_decode( $existing, true );
	if ( ! is_array( $rows ) ) {
		$rows = array();
	}
	$rows[]  = array(
		'program'   => $program,
		'arguments' => $arguments,
	);
	$encoded = json_encode( $rows, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Standalone fake executable records synthetic argv without WordPress loaded.
	file_put_contents( $witness_path, $encoded ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write only the fixture-owned argv witness.
}

/**
 * Format a finite synthetic box as one Poppler metadata field.
 *
 * @param mixed $value Coordinate array candidate.
 * @return string Formatted coordinates or a deliberately invalid marker.
 */
function fake_poppler_box_text( $value ): string {
	if ( ! is_array( $value ) || 4 !== count( $value ) ) {
		return 'bad box';
	}
	return implode(
		' ',
		array_map(
			static function ( $coordinate ): string {
				return is_string( $coordinate ) ? $coordinate : sprintf( '%.4f', (float) $coordinate );
			},
			$value
		)
	);
}

/**
 * Write deterministic numbered page metadata for one synthetic case.
 *
 * @param array<string,mixed> $case_data Synthetic source case.
 * @return void
 */
function fake_poppler_write_metadata( array $case_data ): void {
	$metadata_mode = $case_data['mode'] ?? 'normal';
	$pages         = $case_data['pages'] ?? array();
	$page_count    = $case_data['page_count'] ?? count( $pages );
	if ( ! is_int( $page_count ) || $page_count < 1 || ! is_array( $pages ) ) {
		fake_poppler_fail();
	}
	fake_poppler_output( STDOUT, 'Pages: ' . $page_count . "\n" );
	$limit = $case_data['max_pages'] ?? 3;
	foreach ( $pages as $page_number => $page ) {
		if ( ! is_int( $page_number ) || $page_number < 1 || $page_number > $limit || ! is_array( $page ) ) {
			continue;
		}
		$rotation = $page['rotation'] ?? 0;
		$media    = $page['media'] ?? array( 0, 0, 600, 400 );
		$crop     = $page['crop'] ?? $media;
		if ( 'metadata-bad-rotation' === $metadata_mode && 1 === $page_number ) {
			$rotation = 45;
		}
		if ( 'metadata-extreme-ratio' === $metadata_mode && 1 === $page_number ) {
			$media = array( 0, 0, 1, 100 );
			$crop  = $media;
		}
		if ( 'metadata-cropped' === $metadata_mode && 1 === $page_number ) {
			$crop = array( 0, 0, 599, 400 );
		}
		if ( 'metadata-invalid-number' === $metadata_mode && 1 === $page_number ) {
			$media = array( 0, 0, 'INF', 400 );
			$crop  = $media;
		}
		$page_label     = 'metadata-unpadded' === $metadata_mode ? 'Page ' . $page_number : sprintf( 'Page %4d', $page_number );
		$rotation_value = 'metadata-unpadded' === $metadata_mode ? (string) $rotation : str_pad( (string) $rotation, 3, ' ', STR_PAD_LEFT );
		fake_poppler_output( STDOUT, $page_label . ' rot: ' . $rotation_value . "\n" );
		if ( ! ( 'metadata-incomplete' === $metadata_mode && 1 === $page_number ) ) {
			fake_poppler_output( STDOUT, $page_label . ' MediaBox: ' . fake_poppler_box_text( $media ) . "\n" );
		}
		if ( ! ( 'metadata-incomplete' === $metadata_mode && 1 === $page_number ) ) {
			fake_poppler_output( STDOUT, $page_label . ' CropBox: ' . fake_poppler_box_text( $crop ) . "\n" );
		}
		if ( 'metadata-duplicate' === $metadata_mode && 1 === $page_number ) {
			fake_poppler_output( STDOUT, $page_label . ' rot: ' . $rotation_value . "\n" );
		}
	}
}

/**
 * Write an exact number of bytes to a synthetic child pipe.
 *
 * @param resource $stream Output stream.
 * @param string   $byte Repeated byte.
 * @param int      $length Number of bytes.
 * @return void
 */
function fake_poppler_write_repeated( $stream, string $byte, int $length ): void {
	$chunk = str_repeat( $byte, 8192 );
	while ( $length > 0 ) {
		$count = min( $length, strlen( $chunk ) );
		fwrite( $stream, substr( $chunk, 0, $count ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Generate bounded synthetic stdout or stderr for the quota test.
		$length -= $count;
	}
}

$program   = basename( $argv[0] ?? '' );
$arguments = array_slice( $argv, 1 );

if ( 'fake-poppler.php' === $program && 2 === count( $arguments ) && '--fixture-jpeg' === $arguments[0] ) {
	$jpeg = array(
		'rgb-600x400'  => FAKE_RGB_600X400_JPEG,
		'rgb-600x300'  => FAKE_RGB_600X300_JPEG,
		'gray-600x400' => FAKE_GRAY_600X400_JPEG,
	)[ $arguments[1] ] ?? null;
	if ( ! is_string( $jpeg ) ) {
		fake_poppler_fail();
	}
	fake_poppler_output( STDOUT, fake_poppler_decode_jpeg( $jpeg ) );
	exit( 0 );
}

fake_poppler_record_pid();

if ( 'pdftoppm' === $program && array( '-h' ) === $arguments ) {
	$tool_config_path = __DIR__ . '/tool-config.json';
	$tool_config      = file_exists( $tool_config_path ) ? json_decode( (string) file_get_contents( $tool_config_path ), true ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only static fake-tool configuration in its owned temporary directory.
	if ( ! is_array( $tool_config ) ) {
		fake_poppler_fail();
	}
	if ( 'help-nonzero' === ( $tool_config['mode'] ?? null ) ) {
		fake_poppler_output( STDOUT, "Usage: pdftoppm\n-jpegopt -displayprofile -scale-dimension-before-rotation\n-scale-to-x\n" );
		exit( 23 );
	}
	if ( 'help-missing-option' === ( $tool_config['mode'] ?? null ) ) {
		fake_poppler_output( STDOUT, "Usage: pdftoppm\n-jpegopt -displayprofile -scale-to-x\n" );
		exit( 0 );
	}
	fake_poppler_output( STDOUT, "Usage: pdftoppm\n-jpegopt -displayprofile -scale-dimension-before-rotation -scale-to-x\n" );
	exit( 0 );
}

if ( ! in_array( $program, array( 'pdfinfo', 'pdftoppm' ), true ) ) {
	fake_poppler_fail();
}

$source_path = end( $arguments );
if ( ! is_string( $source_path ) ) {
	fake_poppler_fail();
}
$case_data = fake_poppler_load_case( $source_path );
fake_poppler_record_arguments( $case_data, $arguments, $program );

if ( 'pdfinfo' === $program ) {
	$maximum  = $case_data['max_pages'] ?? null;
	$expected = array( '-f', '1', '-l', is_int( $maximum ) ? (string) $maximum : '', '-box', $source_path );
	if ( $arguments !== $expected ) {
		fake_poppler_fail();
	}
	fake_poppler_write_metadata( $case_data );
	if ( 'info-nonzero' === ( $case_data['mode'] ?? null ) ) {
		exit( 23 );
	}
	exit( 0 );
}

$expected_page  = $case_data['expected_render_page'] ?? null;
$requested_page = isset( $arguments[1] ) && preg_match( '/^[1-9][0-9]*$/D', $arguments[1] ) ? (int) $arguments[1] : null;
if ( ! is_int( $expected_page ) ) {
	$allowed_pages = $case_data['expected_render_pages'] ?? null;
	if ( ! is_array( $allowed_pages ) || ! is_int( $requested_page ) || ! in_array( $requested_page, $allowed_pages, true ) ) {
		fake_poppler_fail();
	}
	$expected_page = $requested_page;
}
$expected_arguments = array(
	'-f',
	is_int( $expected_page ) ? (string) $expected_page : '',
	'-l',
	is_int( $expected_page ) ? (string) $expected_page : '',
	'-singlefile',
	'-scale-dimension-before-rotation',
	'-r',
	'300',
	'-scale-to-x',
	'600',
	'-scale-to-y',
	'-1',
	'-jpeg',
	'-jpegopt',
	'quality=85',
	$source_path,
);
if ( $arguments !== $expected_arguments ) {
	fake_poppler_fail();
}

$render_mode = $case_data['mode'] ?? 'normal';
if ( 'render-deadline' === $render_mode ) {
	usleep( 1000000 );
}
if ( 'render-kill-escalation' === $render_mode ) {
	if ( ! function_exists( 'posix_kill' ) || ! defined( 'SIGSTOP' ) ) {
		exit( 92 );
	}
	$pid_path = $case_data['pid_path'] ?? null;
	if ( ! is_string( $pid_path ) || false === file_put_contents( $pid_path, (string) getmypid() ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write only the owned stopped-child PID witness.
		exit( 93 );
	}
	posix_kill( getmypid(), SIGSTOP );
	exit( 94 );
}
if ( 'stderr-quota' === $render_mode ) {
	fake_poppler_write_repeated( STDERR, 'E', 65537 );
	exit( 0 );
}
if ( 'stdout-quota' === $render_mode ) {
	fake_poppler_write_repeated( STDOUT, 'O', 8388609 );
	exit( 0 );
}
if ( 'simultaneous-drain' === $render_mode ) {
	for ( $index = 0; $index < 256; ++$index ) {
		fake_poppler_output( STDOUT, str_repeat( 'O', 8192 ) );
		fake_poppler_output( STDERR, str_repeat( 'E', 240 ) );
	}
	exit( 0 );
}
if ( 'render-nonzero' === $render_mode || 'render-exit-receipt' === $render_mode ) {
	fake_poppler_output( STDOUT, fake_poppler_decode_jpeg( FAKE_RGB_600X400_JPEG ) );
	exit( 23 );
}
if ( 'render-warning' === $render_mode ) {
	fake_poppler_output( STDERR, "synthetic bounded Poppler warning\n" );
}
if ( 'render-truncated' === $render_mode ) {
	$jpeg = fake_poppler_decode_jpeg( FAKE_RGB_600X400_JPEG );
	fake_poppler_output( STDOUT, substr( $jpeg, 0, -2 ) );
	exit( 0 );
}
if ( 'render-malformed' === $render_mode ) {
	fake_poppler_output( STDOUT, "\xFF\xD8not-jpeg\xFF\xD9" );
	exit( 0 );
}

$jpeg_name = $case_data['jpeg'] ?? 'rgb-600x400';
$jpeg_map  = array(
	'rgb-600x400'  => FAKE_RGB_600X400_JPEG,
	'rgb-600x300'  => FAKE_RGB_600X300_JPEG,
	'gray-600x400' => FAKE_GRAY_600X400_JPEG,
);
$jpeg      = $jpeg_map[ $jpeg_name ] ?? null;
if ( ! is_string( $jpeg ) ) {
	fake_poppler_fail();
}
fake_poppler_output( STDOUT, fake_poppler_decode_jpeg( $jpeg ) );
exit( 0 );

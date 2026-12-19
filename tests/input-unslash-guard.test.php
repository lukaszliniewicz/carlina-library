<?php
/**
 * Ratchet guard against unslashing REST, MCP and CLI input twice.
 *
 * REST and JSON input is already unslashed. Calls under the REST, service and
 * core directories are counted per file, except calls whose argument starts
 * with a superglobal, and compared with tests/fixtures/input-unslash-baseline.json:
 * a count may fall only when the baseline is lowered in the same change, and it
 * may never rise. A file absent from the baseline starts at zero.
 *
 * Run with --print to show the current counts as baseline JSON.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

$project_root  = dirname( __DIR__ );
$baseline_path = __DIR__ . '/fixtures/input-unslash-baseline.json';
$scan_roots    = array(
	'free-library/includes/rest-api',
	'free-library/includes/services',
	'free-library/includes/core',
);
$superglobals  = array( '$_GET', '$_POST', '$_REQUEST', '$_COOKIE', '$_SERVER', '$_FILES' );

/**
 * Stop the guard with one failure.
 *
 * @param string $message Failure description.
 * @return never
 */
function input_unslash_guard_fail( string $message ): never {
	fwrite( STDERR, "FAIL: {$message}\n" );
	exit( 1 );
}

/**
 * Count unslash calls in one source file.
 *
 * A call whose argument starts with a superglobal is deliberate slashing of
 * raw PHP input, so it is not counted.
 *
 * @param string       $source      File contents.
 * @param list<string> $superglobals Superglobal names to exempt.
 * @return int Count of calls to review.
 */
function input_unslash_guard_count( string $source, array $superglobals ): int {
	$matches = preg_match_all( '/\b(?:wp_unslash|stripslashes)\s*\(/', $source, $found, PREG_OFFSET_CAPTURE );
	if ( false === $matches || 0 === $matches ) {
		return 0;
	}
	$count = 0;
	foreach ( $found[0] as $match ) {
		$open = strpos( $source, '(', (int) $match[1] );
		if ( false === $open ) {
			continue;
		}
		$argument = ltrim( substr( $source, $open + 1 ) );
		$exempt   = false;
		foreach ( $superglobals as $superglobal ) {
			if ( 0 === strpos( $argument, $superglobal ) ) {
				$exempt = true;
				break;
			}
		}
		if ( ! $exempt ) {
			++$count;
		}
	}
	return $count;
}

/**
 * Enumerate PHP files under the scanned roots.
 *
 * @param string       $project_root Absolute project root.
 * @param list<string> $scan_roots   Project-relative directories.
 * @return array<string,string> Project-relative path to absolute path, sorted.
 */
function input_unslash_guard_files( string $project_root, array $scan_roots ): array {
	$files = array();
	foreach ( $scan_roots as $relative_root ) {
		$directory = $project_root . '/' . $relative_root;
		if ( ! is_dir( $directory ) ) {
			input_unslash_guard_fail( "missing scan root {$relative_root}" );
		}
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $directory, FilesystemIterator::SKIP_DOTS )
		);
		foreach ( $iterator as $file ) {
			if ( ! $file instanceof SplFileInfo || ! $file->isFile() || 'php' !== strtolower( $file->getExtension() ) ) {
				continue;
			}
			$absolute = str_replace( '\\', '/', $file->getPathname() );
			$relative = substr( $absolute, strlen( $project_root ) + 1 );
			$files[ $relative ] = $absolute;
		}
	}
	ksort( $files );
	return $files;
}

$files   = input_unslash_guard_files( $project_root, $scan_roots );
$current = array();
foreach ( $files as $relative => $absolute ) {
	$source  = file_get_contents( $absolute );
	if ( false === $source ) {
		input_unslash_guard_fail( "could not read {$relative}" );
	}
	$count = input_unslash_guard_count( $source, $superglobals );
	if ( 0 < $count ) {
		$current[ $relative ] = $count;
	}
}

if ( in_array( '--print', array_slice( $argv ?? array(), 1 ), true ) ) {
	echo json_encode( array( 'counts' => $current ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ), "\n";
	exit( 0 );
}

if ( ! is_file( $baseline_path ) ) {
	input_unslash_guard_fail( 'missing tests/fixtures/input-unslash-baseline.json' );
}
$raw = file_get_contents( $baseline_path );
if ( false === $raw ) {
	input_unslash_guard_fail( 'could not read the baseline' );
}
$baseline = json_decode( $raw, true );
if ( ! is_array( $baseline ) || ! isset( $baseline['counts'] ) || ! is_array( $baseline['counts'] ) ) {
	input_unslash_guard_fail( 'the baseline needs a counts object' );
}
$baseline_counts = array();
foreach ( $baseline['counts'] as $path => $count ) {
	if ( ! is_string( $path ) || ! is_int( $count ) || 0 > $count ) {
		input_unslash_guard_fail( 'the baseline counts must be non-negative integers keyed by path' );
	}
	$baseline_counts[ $path ] = $count;
}

$paths    = array_unique( array_merge( array_keys( $current ), array_keys( $baseline_counts ) ) );
$failures = array();
sort( $paths );
foreach ( $paths as $path ) {
	$now = $current[ $path ] ?? 0;
	$was = $baseline_counts[ $path ] ?? 0;
	if ( $now > $was ) {
		$failures[] = "{$path}: {$now} call(s), baseline {$was}; it may never rise";
	} elseif ( $now < $was ) {
		$failures[] = "{$path}: {$now} call(s), baseline {$was}; lower the baseline in the same change";
	}
}

if ( array() !== $failures ) {
	foreach ( $failures as $failure ) {
		fwrite( STDERR, "FAIL: {$failure}\n" );
	}
	exit( 1 );
}

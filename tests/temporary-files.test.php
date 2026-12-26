<?php
/**
 * WordPress loads wp_tempnam() for its own screens only, so a REST request or
 * a scheduled task that needs a temporary file has to load it.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

/**
 * Stop with a message when something does not hold.
 *
 * @param bool   $condition What has to hold.
 * @param string $message   What is said otherwise.
 */
function temporary_files_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

// 1. The helper loads the file when nobody has, and once is enough.
$root = sys_get_temp_dir() . '/fl-temporary-files-' . bin2hex( random_bytes( 6 ) );
mkdir( $root . '/wp-admin/includes', 0700, true );
file_put_contents(
	$root . '/wp-admin/includes/file.php',
	'<?php $GLOBALS["temporary_files_loaded"] = ( $GLOBALS["temporary_files_loaded"] ?? 0 ) + 1; function wp_tempnam( $name = "" ) { return "" === $name ? false : tempnam( sys_get_temp_dir(), "fl-temporary-" ); }'
);
define( 'ABSPATH', $root . '/' );
require dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-files.php';

temporary_files_assert( ! function_exists( 'wp_tempnam' ), 'The test must begin without the function.' );
$first  = Free_Library_Files::temporary( 'subtitle.vtt' );
$second = Free_Library_Files::temporary( 'subtitle.vtt' );
$none   = Free_Library_Files::temporary( '' );
$made   = is_file( $first ) && is_file( $second ) && $first !== $second;
array_map( 'unlink', array_filter( array( $first, $second ) ) );
unlink( $root . '/wp-admin/includes/file.php' );
rmdir( $root . '/wp-admin/includes' );
rmdir( $root . '/wp-admin' );
rmdir( $root );
temporary_files_assert( $made, 'Two calls must give two files.' );
temporary_files_assert( 1 === $GLOBALS['temporary_files_loaded'], 'The file of WordPress must be loaded once.' );
temporary_files_assert( '' === $none, 'A file that could not be made must be an empty string.' );

// 2. No other code calls wp_tempnam() in a function that neither loads it nor asks whether it is there.
$plugin = dirname( __DIR__ ) . '/free-library';
$files  = array( $plugin . '/free-library.php' );
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $plugin . '/includes', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	if ( 'php' === $file->getExtension() ) {
		$files[] = $file->getPathname();
	}
}
$calls = 0;
$bare  = array();
foreach ( $files as $file ) {
	$body = '';
	foreach ( file( $file ) as $number => $line ) {
		if ( preg_match( '/^\s*(?:(?:public|private|protected|static|final|abstract)\s+)*function\s+&?\w+/', $line ) ) {
			$body = '';
		}
		$body .= $line;
		if ( ! preg_match( '/(?<![\'\w])wp_tempnam\s*\(/', $line ) || preg_match( '/^\s*(?:\/\/|\*)/', $line ) ) {
			continue;
		}
		++$calls;
		if ( ! str_contains( $body, 'wp-admin/includes/file.php' ) && ! str_contains( $body, "function_exists( 'wp_tempnam' )" ) ) {
			$bare[] = substr( $file, strlen( $plugin ) + 1 ) . ':' . ( $number + 1 );
		}
	}
}
temporary_files_assert( $calls > 5, 'The search for calls must find those that exist.' );
temporary_files_assert( array() === $bare, 'Use Free_Library_Files::temporary() at ' . implode( ', ', $bare ) );

echo "Temporary files passed.\n";

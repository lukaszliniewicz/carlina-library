<?php
/**
 * Exact file-write helper.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Small filesystem primitives that report an exact outcome.
 */
final class Free_Library_Files {
	/**
	 * A new, empty temporary file.
	 *
	 * WordPress loads wp_tempnam() for its own screens only. A REST request or a
	 * scheduled task has it only when somebody else happened to load it.
	 *
	 * @param string $name Name to start from.
	 * @return string Path, or an empty string when none could be made.
	 */
	public static function temporary( string $name ): string {
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		return (string) wp_tempnam( $name );
	}

	/**
	 * Write bytes and prove that the whole buffer reached the file.
	 *
	 * A short write removes the partial file. Error messages never include
	 * the absolute path.
	 *
	 * @param string $path  Destination path.
	 * @param string $bytes Exact bytes to write.
	 * @param bool   $lock  Whether to request an exclusive write lock.
	 * @return true|WP_Error True on a complete write, an error otherwise.
	 */
	public static function write_exact( string $path, string $bytes, bool $lock = false ): true|WP_Error {
		$written = file_put_contents( $path, $bytes, $lock ? LOCK_EX : 0 );
		if ( strlen( $bytes ) === $written ) {
			return true;
		}
		if ( false !== $written ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Best-effort removal of an unproven partial file; the write error is returned below.
			@unlink( $path );
			return new WP_Error( 'free_library_short_write', __( 'The file was not written completely.', 'free-library' ) );
		}
		return new WP_Error( 'free_library_write_failed', __( 'The file could not be written.', 'free-library' ) );
	}
}

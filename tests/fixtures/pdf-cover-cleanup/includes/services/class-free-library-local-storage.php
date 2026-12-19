<?php
/**
 * Explicit storage fault for the PDF renderer cleanup fixture.
 *
 * @package FreeLibraryTests
 */

/** Keep the real renderer's post-allocation cleanup observable. */
final class Free_Library_Local_Storage {

	/**
	 * Preserve the fixture's relative temporary destination.
	 *
	 * @return string Synthetic temporary folder.
	 */
	public function get_temp_dir() {
		return 'temp/';
	}

	/**
	 * Fail after the real helper has allocated its system JPEG.
	 *
	 * @param array  $file     Prepared upload descriptor.
	 * @param string $dir      Relative destination directory.
	 * @param string $filename Destination file name.
	 * @return never
	 * @throws RuntimeException Always, to exercise system-path cleanup.
	 */
	public function upload_file( $file, $dir, $filename ) {
		unset( $file, $dir, $filename );
		throw new RuntimeException( 'deliberate post-allocation failure' );
	}

	/**
	 * Preserve the inert cleanup result for any uploaded previews.
	 *
	 * @param string $reference Relative preview reference.
	 * @return bool Always successful.
	 */
	public function delete_file( $reference ) {
		unset( $reference );
		return true;
	}
}

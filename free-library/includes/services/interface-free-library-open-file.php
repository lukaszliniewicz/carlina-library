<?php
/**
 * A file that is about to be sent to a reader.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One range of one file, in pieces. The sender works out the range, asks for
 * the first piece with ready(), sends headers only if that worked, and then
 * takes pieces until there are none or the reader has hung up.
 */
interface Free_Library_Open_File {
	/** Size of the whole file in bytes. */
	public function size(): int;

	/**
	 * Make the first piece of a range ready.
	 *
	 * @param int $start  First byte.
	 * @param int $length Number of bytes, within the file; 0 for an empty file.
	 * @return WP_Error|null Why nothing can be sent, or null.
	 */
	public function ready( int $start, int $length ): ?WP_Error;

	/**
	 * The next piece of the range.
	 *
	 * @return string Empty when the range is complete or cannot be completed.
	 * @phpstan-impure
	 */
	public function piece(): string;

	/** Let the file go. */
	public function close(): void;
}

<?php
/**
 * A file that this server holds open.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-free-library-open-file.php';

/**
 * Send a range of an open read handle.
 */
final class Free_Library_Open_Handle implements Free_Library_Open_File {
	/** Bytes read at a time. */
	const PIECE_BYTES = 1048576;

	/**
	 * Open read handle at the start of the file.
	 *
	 * @var resource
	 */
	private $handle;

	/**
	 * Size of the file.
	 *
	 * @var int
	 */
	private $size;

	/**
	 * Bytes of the range still to send.
	 *
	 * @var int
	 */
	private $left = 0;

	/**
	 * Take over an open handle.
	 *
	 * @param resource $handle Open read handle at the start of the file.
	 * @param int      $size   Size of the file.
	 */
	public function __construct( $handle, int $size ) {
		$this->handle = $handle;
		$this->size   = $size;
	}

	/** Size of the whole file in bytes. */
	public function size(): int {
		return $this->size;
	}

	/**
	 * Go to the start of the range.
	 *
	 * @param int $start  First byte.
	 * @param int $length Number of bytes.
	 * @return WP_Error|null
	 */
	public function ready( int $start, int $length ): ?WP_Error {
		// Also back to the beginning: more than one range may be taken from one handle.
		if ( 0 !== fseek( $this->handle, $start ) ) {
			return new WP_Error( 'file_not_readable', __( 'File is not readable.', 'free-library' ), array( 'status' => 500 ) );
		}
		$this->left = $length;
		return null;
	}

	/** The next piece of the range. */
	public function piece(): string {
		if ( $this->left <= 0 || feof( $this->handle ) ) {
			return '';
		}
		$piece = fread( $this->handle, min( self::PIECE_BYTES, $this->left ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Streams a file that may not fit in memory.
		if ( false === $piece ) {
			return '';
		}
		$this->left -= strlen( $piece );
		return $piece;
	}

	/** Close the handle. */
	public function close(): void {
		if ( is_resource( $this->handle ) ) {
			fclose( $this->handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the read handle.
		}
	}
}

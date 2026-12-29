<?php
/**
 * Covers made while a source file is read, in protected storage (ADR-0186).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_EPUB_Extractor', false ) ) {
	require_once __DIR__ . '/class-free-library-epub-extractor.php';
}
if ( ! class_exists( 'Free_Library_Kindle_File', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-kindle-file.php';
}
if ( ! class_exists( 'Free_Library_Poppler_PDF_Renderer', false ) ) {
	require_once __DIR__ . '/class-free-library-poppler-pdf-renderer.php';
}

/**
 * Makes a cover from a proven local file and keeps it by the file's content hash.
 *
 * A cover is an extra: every failure here is a cover that is not there. No path
 * leaves this class.
 */
final class Free_Library_Source_Cover_Store {
	/** Largest image given out. */
	const MAX_BYTES = 20971520;
	/** Most pixels of an image given out. */
	const MAX_PIXELS = 40000000;
	/** Largest image kept from inside an e-book. */
	const MAX_EPUB_BYTES = 2097152;
	/** Deadline for rendering the first page of a PDF. */
	const PAGE_TIMEOUT_MS = 10000;
	/** Most files one sweep looks at. */
	const SWEEP_FILES = 300;
	/** Seconds a new file is left alone, since its analysis may not be recorded yet. */
	const SWEEP_AGE = 3600;

	/**
	 * Per-site WordPress table prefix, which also names this site's directory.
	 *
	 * @var string
	 */
	private $table_prefix;

	/**
	 * Takes the path of a PDF and returns its first page, or null.
	 *
	 * @var callable
	 */
	private $renderer;

	/**
	 * Configure the store.
	 *
	 * @param string        $table_prefix Per-site WordPress prefix.
	 * @param callable|null $renderer     First-page renderer; null uses Poppler.
	 */
	public function __construct( string $table_prefix, ?callable $renderer = null ) {
		$this->table_prefix = $table_prefix;
		$this->renderer     = $renderer ?? static function ( string $path ): ?string {
			$pdf = Free_Library_Poppler_PDF_Renderer::prepare( $path, 1, self::PAGE_TIMEOUT_MS, true );
			return null === $pdf ? null : $pdf->render_page( 1 );
		};
	}

	/**
	 * Check that bytes are an image that may be given out, and measure it.
	 *
	 * @param string|null $bytes Image bytes.
	 * @return array{state:'ok',bytes:string,mime:string,width:int,height:int}|null
	 */
	public static function describe( ?string $bytes ): ?array {
		if ( null === $bytes || strlen( $bytes ) > self::MAX_BYTES ) {
			return null;
		}
		$type    = Free_Library_EPUB_Extractor::image_type( $bytes );
		$details = null === $type ? false : getimagesizefromstring( $bytes );
		if ( false === $details || $details['mime'] !== $type['mime'] || $details[0] < 1 || $details[1] < 1 || $details[0] > intdiv( self::MAX_PIXELS, $details[1] ) ) {
			return null;
		}
		return array(
			'state'  => 'ok',
			'bytes'  => $bytes,
			'mime'   => $type['mime'],
			'width'  => $details[0],
			'height' => $details[1],
		);
	}

	/**
	 * Take the cover out of an e-book, whichever kind it is.
	 *
	 * @param string $path Native path of a proven file.
	 * @return string|null Bytes that nobody has proven to be an image, or null.
	 */
	public static function inside( string $path ): ?string {
		$bytes = Free_Library_Kindle_File::cover( $path ) ?? Free_Library_EPUB_Extractor::read_cover( $path )['bytes'] ?? null;
		return is_string( $bytes ) ? $bytes : null;
	}

	/**
	 * Render the first page of a PDF.
	 *
	 * @param string $path Native path of a proven file.
	 * @return string|null
	 */
	public function page( string $path ): ?string {
		return self::quietly( fn(): ?string => ( $this->renderer )( $path ) );
	}

	/**
	 * Make the cover that is worth keeping of a file being analysed.
	 *
	 * That is the first page of a PDF, and the image inside an e-book that would
	 * otherwise be fetched from another server each time it is shown.
	 *
	 * @param string|null $format Format of the file.
	 * @param string      $path   Native path of the proven file.
	 * @param bool        $remote Whether the source is on another server.
	 * @param string      $hash   Content hash of the file.
	 * @return string|null Bytes of an image that may be given out, or null for none.
	 */
	public function make( ?string $format, string $path, bool $remote, string $hash ): ?string {
		if ( 'pdf' !== $format && ( ! $remote || ! in_array( $format, array( 'epub', 'mobi', 'azw3' ), true ) ) ) {
			return null;
		}
		return self::quietly(
			function () use ( $format, $path, $hash ): ?string {
				// The same content elsewhere, or under another name, has its cover already.
				$bytes = $this->read( $hash )['bytes'] ?? null;
				if ( null !== $bytes ) {
					return $bytes;
				}
				if ( 'pdf' === $format ) {
					$bytes = $this->page( $path );
				} else {
					$bytes = self::inside( $path );
					$bytes = null !== $bytes && strlen( $bytes ) <= self::MAX_EPUB_BYTES ? $bytes : null;
				}
				return self::describe( $bytes )['bytes'] ?? null;
			}
		);
	}

	/**
	 * Read the kept cover of a content hash.
	 *
	 * @param string $hash Content hash.
	 * @return array{state:'ok',bytes:string,mime:string,width:int,height:int}|null
	 */
	public function read( string $hash ): ?array {
		return self::quietly(
			function () use ( $hash ): ?array {
				$reference = $this->reference( $hash );
				$path      = null === $reference ? '' : self::storage()->get_path( $reference );
				if ( '' === $path ) {
					return null;
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A bounded local read.
				$bytes = file_get_contents( $path, false, null, 0, self::MAX_BYTES + 1 );
				return self::describe( is_string( $bytes ) ? $bytes : null );
			}
		);
	}

	/**
	 * Keep a cover under its content hash, whole or not at all.
	 *
	 * @param string $hash  Content hash of the file it was made from.
	 * @param string $bytes Image bytes.
	 * @return bool Whether it is kept.
	 */
	public function keep( string $hash, string $bytes ): bool {
		return true === self::quietly(
			function () use ( $hash, $bytes ): bool {
				$reference = $this->reference( $hash );
				if ( null === $reference || null === self::describe( $bytes ) ) {
					return false;
				}
				$path = self::storage()->get_writable_path( $reference );
				if ( ! is_string( $path ) || '' === $path ) {
					return false;
				}
				$directory = dirname( $path );
				foreach ( array( dirname( $directory ), $directory ) as $level ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Owner-only directory in protected storage.
					if ( ! is_dir( $level ) && ! mkdir( $level, 0700 ) && ! is_dir( $level ) ) {
						return false;
					}
				}
				// Made with mode 0600. It lands elsewhere when the directory cannot be written.
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_tempnam -- A temporary name beside the final one.
				$temporary = tempnam( $directory, 'tmp-' );
				if ( false === $temporary ) {
					return false;
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.WP.AlternativeFunctions.rename_rename -- Written whole, then renamed into place.
				$kept = dirname( $temporary ) === realpath( $directory ) && strlen( $bytes ) === file_put_contents( $temporary, $bytes ) && rename( $temporary, $path );
				if ( ! $kept ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Our own temporary file.
					unlink( $temporary );
				}
				return $kept;
			}
		);
	}

	/**
	 * Remove the kept cover of a content hash, if there is one.
	 *
	 * @param string $hash Content hash.
	 */
	public function forget( string $hash ): void {
		self::quietly(
			function () use ( $hash ): void {
				$reference = $this->reference( $hash );
				$path      = null === $reference ? '' : self::storage()->get_path( $reference );
				if ( '' !== $path && is_file( $path ) ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- A cover of our own.
					unlink( $path );
				}
			}
		);
	}

	/**
	 * Remove covers that no analysis names any more.
	 *
	 * A run looks at the files longest unchecked and marks those it keeps, so
	 * that runs go round all of them without remembering where they were.
	 *
	 * @param object $wpdb Database port.
	 * @return int Files removed.
	 */
	public function sweep( object $wpdb ): int {
		return (int) self::quietly(
			function () use ( $wpdb ): int {
				$directory = self::storage()->get_path( Free_Library_Local_Storage::PROTECTED_SCHEME . 'source-covers/' . $this->table_prefix );
				if ( '' === $directory || ! is_dir( $directory ) ) {
					return 0;
				}
				$ages = array();
				foreach ( new FilesystemIterator( $directory ) as $file ) {
					if ( $file->isFile() ) {
						$ages[ $file->getFilename() ] = $file->getMTime();
					}
				}
				$old = time() - self::SWEEP_AGE;
				asort( $ages );
				$names  = array_slice( array_map( 'strval', array_keys( $ages ) ), 0, self::SWEEP_FILES );
				$hashes = array_values( preg_grep( '/^[a-f0-9]{32}$/D', $names ) );
				$named  = array();
				if ( $hashes ) {
					$in = implode( ',', array_fill( 0, count( $hashes ), '%s' ) );
					// phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery -- The table name is internal, the hashes are prepared and the answer must be current.
					$named = $wpdb->get_col(
						$wpdb->prepare( "SELECT full_hash FROM {$this->table_prefix}free_library_source_object_analyses WHERE full_hash IN ( {$in} )", $hashes )
					);
					// phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery
					// Without a clear answer nothing is removed.
					if ( ! is_array( $named ) || '' !== (string) $wpdb->last_error ) {
						return 0;
					}
				}
				$removed = 0;
				clearstatcache();
				foreach ( $names as $name ) {
					$path = $directory . '/' . $name;
					if ( in_array( $name, $named, true ) ) {
						// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Moves a kept file to the back of the queue.
						touch( $path );
					} elseif ( (int) filemtime( $path ) < $old ) {
						// Its age is read again, since an analysis may have written it anew in the meantime.
						// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- A cover of our own that nothing names.
						$removed += unlink( $path ) ? 1 : 0;
					}
				}
				return $removed;
			}
		);
	}

	/**
	 * Where the cover of a hash is kept.
	 *
	 * @param string $hash Content hash.
	 * @return string|null Protected storage reference, or null for no hash.
	 */
	private function reference( string $hash ): ?string {
		return 1 === preg_match( '/^[a-f0-9]{32}$/D', $hash )
			? Free_Library_Local_Storage::PROTECTED_SCHEME . "source-covers/{$this->table_prefix}/{$hash}"
			: null;
	}

	/** The protected storage, created without touching the public one. */
	private static function storage(): Free_Library_Local_Storage {
		return new Free_Library_Local_Storage( false );
	}

	/**
	 * Run one step that may fail without a warning, which would name a path.
	 *
	 * @param callable $step The step.
	 * @return mixed Its result, or null when it threw.
	 */
	private static function quietly( callable $step ) {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Restored before returning.
		set_error_handler(
			static function (): bool {
				return true;
			}
		);
		try {
			if ( ! class_exists( 'Free_Library_Local_Storage', false ) ) {
				require_once __DIR__ . '/class-free-library-local-storage.php';
			}
			return $step();
		} catch ( Throwable $exception ) {
			return null;
		} finally {
			restore_error_handler();
		}
	}
}

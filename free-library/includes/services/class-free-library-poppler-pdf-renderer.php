<?php
/**
 * Bounded direct-child Poppler renderer for a small set of local PDF pages.
 *
 * The adapter owns no temporary files and returns no process diagnostics. A
 * caller may use its existing renderer fallback whenever this adapter returns
 * null.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Bounded_Native_Command', false ) ) {
	require_once __DIR__ . '/class-free-library-bounded-native-command.php';
}

/**
 * Runs fixed Poppler commands for a bounded set of local PDF page previews.
 */
final class Free_Library_Poppler_PDF_Renderer {
	/** Maximum number of pages admitted by default and absolutely. */
	const DEFAULT_MAX_PAGES = 3;
	/** Default per-page command deadline in milliseconds. */
	const DEFAULT_TIMEOUT_MS = 20000;
	/** Absolute per-page command deadline ceiling in milliseconds. */
	const MAX_TIMEOUT_MS = 20000;
	/** Maximum help and metadata command deadline in milliseconds. */
	const MAX_HELP_TIMEOUT_MS = 2000;
	/** Maximum rendered JPEG bytes captured from stdout. */
	const MAX_STDOUT_BYTES = 8388608;
	/** Maximum discarded child stderr bytes. */
	const MAX_STDERR_BYTES = 65536;
	/** Maximum admitted expected JPEG height in pixels. */
	const MAX_EXPECTED_HEIGHT = 12000;

	/**
	 * Normalized readable local source path.
	 *
	 * @var string
	 */
	private string $pdf_path;

	/**
	 * Resolved native executables.
	 *
	 * @var array{pdftoppm:string,pdfinfo:string}
	 */
	private array $tools;

	/**
	 * Expected JPEG heights keyed by one-based page number.
	 *
	 * @var array<int,int>
	 */
	private array $expected_heights;

	/**
	 * Per-page monotonic deadline in milliseconds.
	 *
	 * @var int
	 */
	private int $timeout_ms;

	/**
	 * Whether pages are drawn as far as their crop box.
	 *
	 * @var bool
	 */
	private bool $cropped;

	/**
	 * Store only the admitted source, tools, page geometry, and timeout.
	 *
	 * @param string                                $pdf_path         Normalized readable local PDF path.
	 * @param array{pdftoppm:string,pdfinfo:string} $tools       Resolved sibling Poppler tools.
	 * @param array<int,int>                        $expected_heights Expected output height for each admitted page.
	 * @param int                                   $timeout_ms       Per-page monotonic deadline.
	 * @param bool                                  $cropped          Whether pages are drawn as far as their crop box.
	 */
	private function __construct( string $pdf_path, array $tools, array $expected_heights, int $timeout_ms, bool $cropped ) {
		$this->pdf_path         = $pdf_path;
		$this->tools            = $tools;
		$this->expected_heights = $expected_heights;
		$this->timeout_ms       = $timeout_ms;
		$this->cropped          = $cropped;
	}

	/**
	 * Prepare a local PDF only when a compatible bounded Poppler installation is ready.
	 *
	 * @param string $pdf_path   Local PDF path.
	 * @param int    $max_pages  Maximum pages to admit; clamped to one through three.
	 * @param int    $timeout_ms Per-command deadline; clamped to one through 20,000 milliseconds.
	 * @param bool   $cropped    Draw the part of a page that a reader shows. Without it a page that shows only a part is not admitted, as ADR-0139 asks of previews.
	 * @return self|null Ready renderer, or null when unavailable, unsupported, or invalid.
	 */
	public static function prepare( string $pdf_path, int $max_pages = self::DEFAULT_MAX_PAGES, int $timeout_ms = self::DEFAULT_TIMEOUT_MS, bool $cropped = false ): ?self {
		if ( ! self::native_runtime_available() ) {
			return null;
		}

		$max_pages       = min( self::DEFAULT_MAX_PAGES, max( 1, $max_pages ) );
		$timeout_ms      = min( self::MAX_TIMEOUT_MS, max( 1, $timeout_ms ) );
		$restore_handler = false;

		try {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Suppress inaccessible-path and native-tool warnings during optional preparation.
			set_error_handler(
				static function (): bool {
					return true;
				}
			);
			$restore_handler = true;

			$real_pdf_path = realpath( $pdf_path );
			if ( ! is_string( $real_pdf_path ) || ! is_file( $real_pdf_path ) || ! is_readable( $real_pdf_path ) ) {
				return null;
			}

			$tools = self::discover_tools( $timeout_ms );
			if ( null === $tools ) {
				return null;
			}

			$metadata_result = Free_Library_Bounded_Native_Command::run(
				array( $tools['pdfinfo'], '-f', '1', '-l', (string) $max_pages, '-box', $real_pdf_path ),
				min( self::MAX_HELP_TIMEOUT_MS, $timeout_ms ),
				self::MAX_STDERR_BYTES
			);
			if ( null === $metadata_result || 0 !== $metadata_result['exit_code'] ) {
				return null;
			}

			$expected_heights = self::parse_page_geometry( $metadata_result['stdout'], $max_pages, $cropped );
			if ( null === $expected_heights ) {
				return null;
			}

			return new self( $real_pdf_path, $tools, $expected_heights, $timeout_ms, $cropped );
		} catch ( Throwable $throwable ) {
			return null;
		} finally {
			if ( $restore_handler ) {
				restore_error_handler();
			}
		}
	}

	/**
	 * Draw one page of a local PDF no larger than a square of the given side.
	 *
	 * @param string $pdf_path Local PDF path.
	 * @param int    $page     One-based page.
	 * @param int    $side     Longest side in pixels.
	 * @return string|null JPEG bytes, or null when the page is not there or cannot be drawn.
	 */
	public static function picture( string $pdf_path, int $page, int $side ): ?string {
		$tools = self::native_runtime_available() ? self::discover_tools( self::DEFAULT_TIMEOUT_MS ) : null;
		$real  = null === $tools ? false : realpath( $pdf_path );
		if ( ! is_string( $real ) || $page < 1 || $side < 1 ) {
			return null;
		}
		$result = Free_Library_Bounded_Native_Command::run(
			array( $tools['pdftoppm'], '-f', (string) $page, '-l', (string) $page, '-singlefile', '-cropbox', '-scale-to', (string) $side, '-jpeg', '-jpegopt', 'quality=75', $real ),
			self::DEFAULT_TIMEOUT_MS,
			self::MAX_STDERR_BYTES,
			self::MAX_STDOUT_BYTES
		);
		return null === $result || 0 !== $result['exit_code'] || "\xFF\xD8" !== substr( $result['stdout'], 0, 2 ) ? null : $result['stdout'];
	}

	/**
	 * Return the number of admitted pages.
	 *
	 * @return int Admitted page count.
	 */
	public function page_count(): int {
		return count( $this->expected_heights );
	}

	/**
	 * Render one admitted page to bounded RGB JPEG bytes.
	 *
	 * @param int $page One-based admitted page number.
	 * @return string|null Complete validated RGB JPEG bytes, or null on any failure.
	 */
	public function render_page( int $page ): ?string {
		if ( ! array_key_exists( $page, $this->expected_heights ) ) {
			return null;
		}

		try {
			$result = Free_Library_Bounded_Native_Command::run(
				array(
					$this->tools['pdftoppm'],
					'-f',
					(string) $page,
					'-l',
					(string) $page,
					'-singlefile',
					...( $this->cropped ? array( '-cropbox' ) : array() ),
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
					$this->pdf_path,
				),
				$this->timeout_ms,
				self::MAX_STDERR_BYTES,
				self::MAX_STDOUT_BYTES
			);
			if ( null === $result || 0 !== $result['exit_code'] ) {
				return null;
			}

			$jpeg = $result['stdout'];
			if ( strlen( $jpeg ) < 4 || "\xFF\xD8" !== substr( $jpeg, 0, 2 ) || "\xFF\xD9" !== substr( $jpeg, -2 ) ) {
				return null;
			}

			$restore_handler = false;
			try {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Suppress malformed-image warnings while validating untrusted native output.
				set_error_handler(
					static function (): bool {
						return true;
					}
				);
				$restore_handler = true;
				$image           = getimagesizefromstring( $jpeg );
			} finally {
				if ( $restore_handler ) {
					restore_error_handler();
				}
			}
			if ( ! is_array( $image ) || IMAGETYPE_JPEG !== $image[2] || 3 !== ( $image['channels'] ?? null ) ) {
				return null;
			}
			if ( 600 !== $image[0] || $image[1] < 1 || $image[1] > self::MAX_EXPECTED_HEIGHT ) {
				return null;
			}

			if ( abs( $image[1] - $this->expected_heights[ $page ] ) > 2 ) {
				return null;
			}

			return $jpeg;
		} catch ( Throwable $throwable ) {
			return null;
		}
	}

	/**
	 * Check the required POSIX and native stream facilities before discovery.
	 *
	 * @return bool Whether this process can supervise the fixed native commands.
	 */
	private static function native_runtime_available(): bool {
		if ( '/' !== DIRECTORY_SEPARATOR ) {
			return false;
		}

		foreach (
			array(
				'set_error_handler',
				'restore_error_handler',
				'proc_open',
				'proc_get_status',
				'proc_terminate',
				'proc_close',
				'hrtime',
				'stream_set_blocking',
				'stream_select',
				'fread',
				'feof',
				'fclose',
				'getimagesizefromstring',
			)
			as $function_name
		) {
			if ( ! function_exists( $function_name ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Resolve only the configured tool pair or the finite supported search paths.
	 *
	 * @param int $timeout_ms Caller timeout ceiling.
	 * @return array{pdftoppm:string,pdfinfo:string}|null Ready tool pair.
	 */
	private static function discover_tools( int $timeout_ms ): ?array {
		$candidates = array();
		if ( defined( 'FREE_LIBRARY_PDFTOPPM_BINARY' ) ) {
			$configured = constant( 'FREE_LIBRARY_PDFTOPPM_BINARY' );
			if ( false === $configured ) {
				return null;
			}
			if ( ! is_string( $configured ) || '' === $configured || ! self::is_absolute_path( $configured ) ) {
				return null;
			}
			$candidates[] = $configured;
		} else {
			$candidates[] = '/usr/bin/pdftoppm';
			$candidates[] = '/usr/local/bin/pdftoppm';
			$path_value   = getenv( 'PATH' );
			if ( is_string( $path_value ) ) {
				foreach ( explode( PATH_SEPARATOR, $path_value ) as $directory ) {
					if ( self::is_absolute_path( $directory ) ) {
						$candidates[] = rtrim( $directory, '/' ) . '/pdftoppm';
					}
				}
			}
		}

		$seen = array();
		foreach ( $candidates as $candidate ) {
			if ( isset( $seen[ $candidate ] ) ) {
				continue;
			}
			$seen[ $candidate ] = true;
			$tools              = self::attest_candidate( $candidate, $timeout_ms );
			if ( null !== $tools ) {
				return $tools;
			}
			if ( defined( 'FREE_LIBRARY_PDFTOPPM_BINARY' ) ) {
				return null;
			}
		}

		return null;
	}

	/**
	 * Attest a candidate and the pdfinfo sibling from its original directory.
	 *
	 * @param string $candidate Candidate pdftoppm path before realpath resolution.
	 * @param int    $timeout_ms Caller timeout ceiling.
	 * @return array{pdftoppm:string,pdfinfo:string}|null Ready real paths.
	 */
	private static function attest_candidate( string $candidate, int $timeout_ms ): ?array {
		if ( ! self::is_absolute_path( $candidate ) || ! is_file( $candidate ) || ! is_executable( $candidate ) ) {
			return null;
		}

		$info_candidate = rtrim( dirname( $candidate ), '/' ) . '/pdfinfo';
		if ( ! is_file( $info_candidate ) || ! is_executable( $info_candidate ) ) {
			return null;
		}

		$pdftoppm = realpath( $candidate );
		$pdfinfo  = realpath( $info_candidate );
		if ( ! is_string( $pdftoppm ) || ! is_string( $pdfinfo ) || ! is_file( $pdftoppm ) || ! is_file( $pdfinfo ) || ! is_executable( $pdftoppm ) || ! is_executable( $pdfinfo ) ) {
			return null;
		}

		$help = Free_Library_Bounded_Native_Command::run(
			array( $pdftoppm, '-h' ),
			min( self::MAX_HELP_TIMEOUT_MS, $timeout_ms ),
			self::MAX_STDERR_BYTES
		);
		if ( null === $help || 0 !== $help['exit_code'] ) {
			return null;
		}

		$help_text = $help['stdout'] . $help['stderr'];
		if ( '' === trim( $help_text ) ) {
			return null;
		}
		foreach ( array( '-jpegopt', '-displayprofile', '-scale-dimension-before-rotation', '-scale-to-x' ) as $required_option ) {
			if ( false === strpos( $help_text, $required_option ) ) {
				return null;
			}
		}
		if ( ! preg_match( '/^(?:Usage:\s*pdftoppm\b|pdftoppm(?:\s+version)?\b)/im', $help_text ) ) {
			return null;
		}

		return array(
			'pdftoppm' => $pdftoppm,
			'pdfinfo'  => $pdfinfo,
		);
	}

	/**
	 * Parse the exact numbered metadata rows required for the admitted page range.
	 *
	 * @param string $metadata Bounded pdfinfo stdout.
	 * @param int    $max_pages Already clamped page ceiling.
	 * @param bool   $cropped Whether pages are drawn as far as their crop box.
	 * @return array<int,int>|null Expected height per admitted page.
	 */
	private static function parse_page_geometry( string $metadata, int $max_pages, bool $cropped ): ?array {
		$page_count      = null;
		$page_count_rows = 0;
		$page_rows       = array();
		$lines           = preg_split( '/\r\n|\n|\r/', $metadata );
		if ( ! is_array( $lines ) ) {
			return null;
		}

		foreach ( $lines as $line ) {
			if ( 0 === strpos( $line, 'Pages:' ) ) {
				++$page_count_rows;
				if ( ! preg_match( '/^Pages:[ \t]*([1-9][0-9]*)[ \t]*$/D', $line, $matches ) ) {
					return null;
				}
				$parsed_count = filter_var( $matches[1], FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
				if ( ! is_int( $parsed_count ) ) {
					return null;
				}
				$page_count = $parsed_count;
				continue;
			}

			if ( ! preg_match( '/^Page[ \t]+/', $line ) ) {
				continue;
			}

			if ( preg_match( '/^Page[ \t]+([0-9]+)[ \t]+(rot|MediaBox|CropBox):/', $line, $field_match ) ) {
				$page_number = self::parse_page_number( $field_match[1] );
				if ( null === $page_number ) {
					return null;
				}
				$field = $field_match[2];
				if ( ! preg_match( '/^Page[ \t]+[0-9]+[ \t]+(?:rot|MediaBox|CropBox):[ \t]*(.*?)[ \t]*$/D', $line, $value_match ) ) {
					return null;
				}
				if ( ! isset( $page_rows[ $page_number ] ) ) {
					$page_rows[ $page_number ] = array();
				}
				if ( array_key_exists( $field, $page_rows[ $page_number ] ) ) {
					return null;
				}

				if ( 'rot' === $field ) {
					if ( ! preg_match( '/^[+-]?[0-9]+$/D', $value_match[1] ) ) {
						return null;
					}
					$page_rows[ $page_number ][ $field ] = (int) $value_match[1];
				} else {
					$box = self::parse_box( $value_match[1] );
					if ( null === $box ) {
						return null;
					}
					$page_rows[ $page_number ][ $field ] = $box;
				}
				continue;
			}

			if ( preg_match( '/^Page[ \t]+[0-9]+[ \t]+(?:rot|MediaBox|CropBox):/', $line ) ) {
				return null;
			}
		}

		if ( 1 !== $page_count_rows || ! is_int( $page_count ) ) {
			return null;
		}

		$expected_count = min( $page_count, $max_pages );
		$expected       = array();
		for ( $page = 1; $page <= $expected_count; ++$page ) {
			if ( ! isset( $page_rows[ $page ] ) || 3 !== count( $page_rows[ $page ] ) || ! array_key_exists( 'rot', $page_rows[ $page ] ) || ! array_key_exists( 'MediaBox', $page_rows[ $page ] ) || ! array_key_exists( 'CropBox', $page_rows[ $page ] ) ) {
				return null;
			}

			$rotation = $page_rows[ $page ]['rot'];
			$media    = $page_rows[ $page ]['MediaBox'];
			$crop     = $page_rows[ $page ]['CropBox'];
			if ( ! in_array( $rotation, array( 0, 90, 180, 270 ), true ) || ( ! $cropped && $media !== $crop ) ) {
				return null;
			}

			$width  = $crop[2] - $crop[0];
			$height = $crop[3] - $crop[1];
			if ( ! is_finite( $width ) || ! is_finite( $height ) || $width <= 0 || $height <= 0 ) {
				return null;
			}
			if ( 90 === $rotation || 270 === $rotation ) {
				$dimension = $width;
				$width     = $height;
				$height    = $dimension;
			}

			$scaled_height = 600 * $height / $width;
			if ( ! is_finite( $scaled_height ) || $scaled_height < 1 ) {
				return null;
			}
			$expected_height = (int) ceil( $scaled_height );
			if ( $expected_height < 1 || $expected_height > self::MAX_EXPECTED_HEIGHT ) {
				return null;
			}
			$expected[ $page ] = $expected_height;
		}

		return $expected;
	}

	/**
	 * Parse a small positive page number without accepting integer overflow.
	 *
	 * @param string $value Decimal page number.
	 * @return int|null Parsed page number.
	 */
	private static function parse_page_number( string $value ): ?int {
		$parsed = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		return is_int( $parsed ) ? $parsed : null;
	}

	/**
	 * Parse exactly four finite decimal values from a Poppler box field.
	 *
	 * @param string $value Box coordinates.
	 * @return array{0:float,1:float,2:float,3:float}|null Parsed finite coordinates.
	 */
	private static function parse_box( string $value ): ?array {
		$parts = preg_split( '/[ \t]+/', trim( $value ) );
		if ( ! is_array( $parts ) || 4 !== count( $parts ) ) {
			return null;
		}

		$coordinates = array();
		foreach ( $parts as $part ) {
			if ( ! preg_match( '/^[+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)(?:[eE][+-]?[0-9]+)?$/D', $part ) ) {
				return null;
			}
			$coordinate = (float) $part;
			if ( ! is_finite( $coordinate ) ) {
				return null;
			}
			$coordinates[] = $coordinate;
		}

		return array( $coordinates[0], $coordinates[1], $coordinates[2], $coordinates[3] );
	}

	/**
	 * Check that a supplied path is absolute in the supported POSIX runtime.
	 *
	 * @param string $path Candidate path.
	 * @return bool Whether the path is absolute and contains no NUL byte.
	 */
	private static function is_absolute_path( string $path ): bool {
		return '' !== $path && '/' === $path[0] && false === strpos( $path, "\0" );
	}
}

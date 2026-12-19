<?php
/**
 * Bounded native PDF outline extraction without navigation authority or caching.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Bounded_Native_Command', false ) ) {
	require_once __DIR__ . '/class-free-library-bounded-native-command.php';
}

/** Extract physical-page bookmarks using a supervised fixed Poppler command. */
final class Free_Library_PDF_Outline_Extractor {
	const MAX_OUTPUT = 2097152;

	/**
	 * Raw optional process runner input; only null selects the native runner.
	 *
	 * @var mixed
	 */
	private $runner;

	/**
	 * Retain the injected value so only null selects production supervision.
	 *
	 * @param mixed $runner Optional process runner double.
	 */
	public function __construct( $runner = null ) {
		$this->runner = $runner;
	}

	/**
	 * Native PDF outlines only; body text never supplies navigation.
	 *
	 * @param mixed $path Raw source locator; command admission requires a non-empty string without NUL.
	 * @return array<mixed>
	 */
	public function extract( $path ) {
		$failure = array(
			'status'      => 'unavailable',
			'entries'     => array(),
			'source_kind' => 'pdf_outline',
		);
		if ( ! is_string( $path ) || '' === $path || false !== strpos( $path, "\0" ) ) {
			return $failure;
		}

		$tools = $this->resolve_tools();
		if ( null === $tools ) {
			return $failure;
		}

		$info = $this->run( array( $tools['pdfinfo'], $path ) );
		if ( is_wp_error( $info ) || ! preg_match( '/^Pages:\s+(\d+)\s*$/m', $info, $matches ) || (int) $matches[1] < 1 ) {
			return $failure;
		}
		$pages = (int) $matches[1];
		$xml   = $this->run( array( $tools['pdftohtml'], '-xml', '-i', '-f', '1', '-l', '1', '-stdout', $path ) );
		if ( is_wp_error( $xml ) || ! class_exists( 'DOMDocument' ) || preg_match( '/<!\s*ENTITY\b|<!\s*DOCTYPE[^>]*\[/i', $xml ) ) {
			return $failure;
		}
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM exposes fixed native property names.
		$dom                     = new DOMDocument();
		$dom->resolveExternals   = false;
		$dom->substituteEntities = false;
		$previous                = libxml_use_internal_errors( true );
		try {
			$loaded = $dom->loadXML( $xml, LIBXML_NONET );
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors( $previous );
		}
		if ( ! $loaded || ! $dom->documentElement || 'pdf2xml' !== $dom->documentElement->nodeName ) {
			return $failure;
		}
		$count   = 0;
		$parse   = function ( $outline, $depth ) use ( &$parse, &$count, $pages ) {
			if ( $depth > Free_Library_Version_TOC_Service::MAX_DEPTH ) {
				return null;
			}
			$entries = array();
			foreach ( $outline->childNodes as $node ) {
				if ( ! $node instanceof DOMElement ) {
					continue;
				}
				if ( 'item' === $node->nodeName ) {
					$page = $node->getAttribute( 'page' );
					if ( ! preg_match( '/^[1-9][0-9]*$/D', $page ) || (int) $page > $pages || ++$count > Free_Library_Version_TOC_Service::MAX_NODES ) {
						return null;
					}
					$entries[] = array(
						'label'    => $node->textContent,
						'target'   => array(
							'type' => 'pdf',
							'page' => (int) $page,
						),
						'children' => array(),
					);
				} elseif ( 'outline' === $node->nodeName ) {
					if ( empty( $entries ) ) {
						return null;
					}
					$children = $parse( $node, $depth + 1 );
					if ( null === $children ) {
						return null;
					}
					$index                         = count( $entries ) - 1;
					$entries[ $index ]['children'] = array_merge( $entries[ $index ]['children'], $children );
				} else {
					return null;
				}
			}
			return $entries;
		};
		$entries = array();
		foreach ( $dom->documentElement->childNodes as $node ) {
			if ( $node instanceof DOMElement && 'outline' === $node->nodeName ) {
				$tree = $parse( $node, 1 );
				if ( null === $tree ) {
					return $failure;
				}
				$entries = array_merge( $entries, $tree );
			}
		}
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		return array(
			'status'      => empty( $entries ) ? 'empty' : 'ready',
			'entries'     => $entries,
			'source_kind' => 'pdf_outline',
		);
	}

	/**
	 * Resolve the Poppler executables the preview renderer also uses.
	 *
	 * The configured pdftoppm binary is exclusive, as for previews; otherwise the
	 * finite supported paths and PATH are searched. An injected runner keeps the
	 * bare command names, so its protocol stays exact.
	 *
	 * @return array{pdfinfo:string,pdftohtml:string}|null Ready tool pair, or null when none exists.
	 */
	private function resolve_tools() {
		if ( null !== $this->runner ) {
			return array(
				'pdfinfo'   => 'pdfinfo',
				'pdftohtml' => 'pdftohtml',
			);
		}
		$directories = array();
		if ( defined( 'FREE_LIBRARY_PDFTOPPM_BINARY' ) ) {
			$configured = constant( 'FREE_LIBRARY_PDFTOPPM_BINARY' );
			if ( false === $configured ) {
				return null;
			}
			if ( ! is_string( $configured ) || '' === $configured || '/' !== $configured[0] ) {
				return null;
			}
			$directories[] = dirname( $configured );
		} else {
			$directories[] = '/usr/bin';
			$directories[] = '/usr/local/bin';
			$path_value    = getenv( 'PATH' );
			if ( is_string( $path_value ) ) {
				foreach ( explode( PATH_SEPARATOR, $path_value ) as $directory ) {
					if ( '' !== $directory && '/' === $directory[0] ) {
						$directories[] = rtrim( $directory, '/' );
					}
				}
			}
		}
		foreach ( array_unique( $directories ) as $directory ) {
			$tools = $this->attest_tools( $directory . '/pdfinfo', $directory . '/pdftohtml' );
			if ( null !== $tools ) {
				return $tools;
			}
		}
		return null;
	}

	/**
	 * Attest an executable Poppler pair before it is ever passed a PDF.
	 *
	 * Both tools must identify themselves as Poppler, so an unrelated program
	 * that happens to be named pdfinfo or pdftohtml is refused.
	 *
	 * @param string $info_candidate Candidate pdfinfo path.
	 * @param string $html_candidate Candidate pdftohtml path.
	 * @return array{pdfinfo:string,pdftohtml:string}|null Ready real paths.
	 */
	private function attest_tools( $info_candidate, $html_candidate ) {
		if ( ! is_file( $info_candidate ) || ! is_executable( $info_candidate ) || ! is_file( $html_candidate ) || ! is_executable( $html_candidate ) ) {
			return null;
		}
		$info = realpath( $info_candidate );
		$html = realpath( $html_candidate );
		if ( ! is_string( $info ) || ! is_string( $html ) || ! is_file( $info ) || ! is_file( $html ) || ! is_executable( $info ) || ! is_executable( $html ) ) {
			return null;
		}
		$info_version = $this->probe( array( $info, '-v' ) );
		if ( null === $info_version || ! preg_match( '/\bpdfinfo\s+version\s+\d/i', $info_version ) || false === stripos( $info_version, 'poppler' ) ) {
			return null;
		}
		$html_help = $this->probe( array( $html, '-h' ) );
		if ( null === $html_help || ! preg_match( '/\bpdftohtml\s+version\s+\d/i', $html_help ) || false === stripos( $html_help, 'poppler' ) ) {
			return null;
		}
		return array(
			'pdfinfo'   => $info,
			'pdftohtml' => $html,
		);
	}

	/**
	 * Run one bounded identification command and return its combined output.
	 *
	 * @param list<string> $arguments Tool and identification flag.
	 * @return string|null Combined output of a successful command, or null.
	 */
	private function probe( $arguments ) {
		$result = Free_Library_Bounded_Native_Command::run( $arguments, 5000, 65536, 65536, array( 'PATH' => '/usr/bin:/bin' ) );
		return is_array( $result ) && 0 === $result['exit_code'] ? $result['stdout'] . $result['stderr'] : null;
	}

	/**
	 * Use an injected callback or the shared bounded native direct-child runner.
	 *
	 * @param list<string> $arguments Fixed executable and admitted arguments.
	 * @return string|WP_Error
	 */
	private function run( $arguments ) {
		if ( null !== $this->runner ) {
			if ( ! is_callable( $this->runner ) ) {
				return $this->error( 'navigation_process_failed', 503 );
			}
			$result = call_user_func( $this->runner, $arguments );
			return is_string( $result ) && strlen( $result ) <= self::MAX_OUTPUT ? $result : $this->error( 'navigation_process_failed', 503 );
		}
		if ( ! function_exists( 'proc_open' ) ) {
			return $this->error( 'navigation_process_unavailable', 503 );
		}
		$result = Free_Library_Bounded_Native_Command::run(
			$arguments,
			10000,
			65536,
			self::MAX_OUTPUT,
			array( 'PATH' => '/usr/bin:/bin' )
		);
		if ( null === $result || 0 !== $result['exit_code'] ) {
			return $this->error( 'navigation_process_failed', 503 );
		}
		return $result['stdout'];
	}
	/**
	 * Return a finite extraction failure without process output or local paths.
	 *
	 * @param string $code Finite process failure code.
	 * @param int    $status Error status.
	 * @return WP_Error
	 */
	private function error( $code, $status ) {
		return new WP_Error( $code, 'PDF outline extraction is unavailable.', array( 'status' => $status ) );
	}
}

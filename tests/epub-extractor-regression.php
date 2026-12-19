<?php
/**
 * EPUB extractor regressions: cover storage capability and UTF-16 entity policy.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

if ( ! function_exists( 'apply_filters' ) ) {
	/**
	 * Pass a value through an unattached filter.
	 *
	 * @param string $hook  Filter name.
	 * @param mixed  $value Value.
	 * @return mixed
	 */
	function apply_filters( $hook, $value ) {
		return $value;
	}
}
if ( ! function_exists( 'get_current_user_id' ) ) {
	/** Return no current user. */
	function get_current_user_id() {
		return 0;
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	/**
	 * Check for a WordPress error.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	function is_wp_error( $value ) {
		return $value instanceof WP_Error;
	}
}
if ( ! class_exists( 'WP_Error' ) ) {
	/** Minimal WordPress error for the extractor's TOC warnings. */
	class WP_Error {
		/** @var string */
		private $code;
		/** @var string */
		private $message;
		/** @var array<mixed> */
		private $data;

		/**
		 * @param string  $code Error code.
		 * @param string  $message Error message.
		 * @param mixed[] $data Error data.
		 */
		public function __construct( $code = '', $message = '', $data = array() ) {
			$this->code    = (string) $code;
			$this->message = (string) $message;
			$this->data    = is_array( $data ) ? $data : array();
		}

		/** @return string */
		public function get_error_code() {
			return $this->code;
		}

		/** @return string */
		public function get_error_message() {
			return $this->message;
		}
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-epub-extractor.php';

$epub_checks = 0;
/**
 * Assert one extractor expectation.
 *
 * @param bool   $condition Assertion.
 * @param string $message Failure description.
 * @return void
 */
function epub_check( $condition, string $message ): void {
	global $epub_checks;
	++$epub_checks;
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $message . "\n" );
		exit( 1 );
	}
}

/**
 * Build a temporary EPUB archive from named entries.
 *
 * @param array<string,string> $files Entry name to bytes.
 * @return string Archive path.
 */
function epub_fixture( array $files ): string {
	$path = tempnam( sys_get_temp_dir(), 'fl-epub-test-' );
	$zip  = new ZipArchive();
	epub_check( true === $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE ), 'The fixture archive opens.' );
	foreach ( $files as $name => $bytes ) {
		$zip->addFromString( $name, $bytes );
		if ( 'mimetype' === $name ) {
			$zip->setCompressionName( 'mimetype', ZipArchive::CM_STORE );
		}
	}
	$zip->close();
	return $path;
}

$container = '<?xml version="1.0"?><container xmlns="urn:oasis:names:tc:opendocument:xmlns:container" version="1.0"><rootfiles><rootfile full-path="OEBPS/package.opf" media-type="application/oebps-package+xml"/></rootfiles></container>';
$nav       = '<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops"><body><nav epub:type="toc"><ol><li><a href="chapter.xhtml">Start</a></li></ol></nav></body></html>';
$chapter   = '<html xmlns="http://www.w3.org/1999/xhtml"><body><h1>Start</h1></body></html>';

// Cover candidates are not read or decoded when the storage cannot keep them.
$cover_opf = '<?xml version="1.0" encoding="UTF-8"?><package xmlns="http://www.idpf.org/2007/opf" version="3.0"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>Cover</dc:title><dc:language>en</dc:language></metadata><manifest><item id="cover" href="cover.gif" media-type="image/gif" properties="cover-image"/><item id="nav" href="nav.xhtml" media-type="application/xhtml+xml" properties="nav"/><item id="ch1" href="chapter.xhtml" media-type="application/xhtml+xml"/></manifest><spine><itemref idref="ch1"/></spine></package>';
$cover_path = epub_fixture(
	array(
		'mimetype'             => 'application/epub+zip',
		'META-INF/container.xml' => $container,
		'OEBPS/package.opf'    => $cover_opf,
		'OEBPS/nav.xhtml'      => $nav,
		'OEBPS/chapter.xhtml'  => $chapter,
		// Not a decodable image: a decode would warn about it.
		'OEBPS/cover.gif'      => 'not an image',
	)
);
$cover_result   = Free_Library_EPUB_Extractor::extract( $cover_path, new stdClass() );
$cover_warnings = array_column( $cover_result['warnings'], 'code' );
epub_check( null === $cover_result['cover'], 'A cover is not returned for storage that cannot keep it.' );
epub_check( in_array( 'cover_storage_unavailable', $cover_warnings, true ), 'Unusable cover storage is reported once.' );
epub_check( ! in_array( 'invalid_cover_image', $cover_warnings, true ), 'Cover candidates are not decoded for storage that cannot keep them.' );
unlink( $cover_path );

// A UTF-16 package with an internal entity is refused, not parsed and expanded.
$entity_opf = '<?xml version="1.0" encoding="UTF-16"?><!DOCTYPE package [<!ENTITY hello "Expanded">]><package xmlns="http://www.idpf.org/2007/opf" version="3.0"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>&hello;</dc:title><dc:language>en</dc:language></metadata><manifest><item id="nav" href="nav.xhtml" media-type="application/xhtml+xml" properties="nav"/></manifest><spine/></package>';
$entity_path = epub_fixture(
	array(
		'mimetype'              => 'application/epub+zip',
		'META-INF/container.xml' => $container,
		'OEBPS/package.opf'     => "\xFF\xFE" . mb_convert_encoding( $entity_opf, 'UTF-16LE', 'UTF-8' ),
		'OEBPS/nav.xhtml'       => $nav,
	)
);
$entity_result   = Free_Library_EPUB_Extractor::extract( $entity_path );
$entity_warnings = array_column( $entity_result['warnings'], 'code' );
epub_check( 'Expanded' !== $entity_result['metadata']['title'], 'An internal entity in a UTF-16 package is not expanded into metadata.' );
epub_check( in_array( 'package_xml_entity_forbidden', $entity_warnings, true ), 'A UTF-16 package declaring an entity is refused with the entity warning.' );
unlink( $entity_path );

// An ordinary XHTML DOCTYPE declares no entities and is still accepted.
$plain_opf    = '<?xml version="1.0" encoding="UTF-8"?><package xmlns="http://www.idpf.org/2007/opf" version="3.0"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>Doctype</dc:title><dc:language>en</dc:language></metadata><manifest><item id="nav" href="nav.xhtml" media-type="application/xhtml+xml" properties="nav"/><item id="ch1" href="chapter.xhtml" media-type="application/xhtml+xml"/></manifest><spine><itemref idref="ch1"/></spine></package>';
$doctype_nav  = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.1//EN" "http://www.w3.org/TR/xhtml11/DTD/xhtml11.dtd"><html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops"><body><nav epub:type="toc"><ol><li><a href="chapter.xhtml">Start</a></li></ol></nav></body></html>';
$doctype_path = epub_fixture(
	array(
		'mimetype'              => 'application/epub+zip',
		'META-INF/container.xml' => $container,
		'OEBPS/package.opf'     => $plain_opf,
		'OEBPS/nav.xhtml'       => $doctype_nav,
		'OEBPS/chapter.xhtml'   => $chapter,
	)
);
$doctype_result = Free_Library_EPUB_Extractor::extract( $doctype_path );
epub_check(
	'complete' === $doctype_result['toc']['status'] && 1 === count( $doctype_result['toc']['entries'] ),
	'An ordinary XHTML DOCTYPE without entity declarations is accepted.'
);
unlink( $doctype_path );

echo 'EPUB extractor regression tests passed (' . $epub_checks . " assertions).\n";

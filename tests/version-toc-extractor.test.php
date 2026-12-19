<?php

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

final class WP_Error {
    private string $code;

    public function __construct( string $code, string $message = '', array $data = array() ) { $this->code = $code; }
    public function get_error_code(): string { return $this->code; }
}

function is_wp_error( $value ): bool { return $value instanceof WP_Error; }

function toc_extractor_assert( bool $condition, string $message ): void {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

function toc_extractor_archive( string $path, string $opf, array $resources ): void {
    $zip = new ZipArchive();
    toc_extractor_assert( true === $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE ), 'The fixture archive can be created.' );
    $zip->addFromString( 'mimetype', 'application/epub+zip' );
    $zip->setCompressionName( 'mimetype', ZipArchive::CM_STORE );
    $zip->addFromString( 'META-INF/container.xml', '<container xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="OEBPS/package.opf" media-type="application/oebps-package+xml"/></rootfiles></container>' );
    $zip->addFromString( 'OEBPS/package.opf', $opf );
    foreach ( $resources as $name => $content ) $zip->addFromString( $name, $content );
    toc_extractor_assert( true === $zip->close(), 'The fixture archive can be closed.' );
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-epub-extractor.php';

$epub3_opf = '<package xmlns="http://www.idpf.org/2007/opf" xmlns:dc="http://purl.org/dc/elements/1.1/" version="3.0"><metadata><dc:title>Navigation fixture</dc:title></metadata><manifest><item id="nav" href="nav/nav.xhtml" media-type="application/xhtml+xml" properties="foo nav"/><item id="chapter" href="Text/chapter.xhtml" media-type="application/xhtml+xml"/><item id="other" href="Text/other.xhtml" media-type="application/xhtml+xml"/></manifest><spine><itemref idref="chapter"/></spine></package>';
$epub3_nav = '<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops"><body><nav epub:type="landmarks toc"><ol><li><a href="https://invalid.example/chapter.xhtml">Unsafe</a><ol><li><a href="../Text/chapter.xhtml?view=1#part">Chapter <img alt="ignored"/></a></li></ol></li><li><span><img alt="Grouped section"/></span><ol><li><a href="../Text/other.xhtml#start">Other</a></li></ol></li></ol></nav></body></html>';
$epub2_opf = '<package xmlns="http://www.idpf.org/2007/opf" xmlns:dc="http://purl.org/dc/elements/1.1/" version="2.0"><metadata><dc:title>NCX fixture</dc:title></metadata><manifest><item id="ncx" href="toc.ncx" media-type="application/x-dtbncx+xml"/><item id="chapter" href="Text/chapter.xhtml" media-type="application/xhtml+xml"/></manifest><spine toc="ncx"><itemref idref="chapter"/></spine></package>';
$epub2_ncx = '<ncx xmlns="http://www.daisy.org/z3986/2005/ncx/"><navMap><navPoint id="one"><navLabel><text>One</text></navLabel><content src="Text/chapter.xhtml#one"/><navPoint id="child"><navLabel><text>Child</text></navLabel><content src="Text/chapter.xhtml#child"/></navPoint></navPoint></navMap></ncx>';
$fallback_opf = '<package xmlns="http://www.idpf.org/2007/opf" xmlns:dc="http://purl.org/dc/elements/1.1/" version="3.0"><metadata><dc:title>Fallback fixture</dc:title></metadata><manifest><item id="nav" href="nav/nav.xhtml" media-type="application/xhtml+xml" properties="nav"/><item id="ncx" href="toc.ncx" media-type="application/x-dtbncx+xml"/><item id="chapter" href="Text/chapter.xhtml" media-type="application/xhtml+xml"/></manifest><spine toc="ncx"><itemref idref="chapter"/></spine></package>';
$fallback_nav = '<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops"><body><nav epub:type="toc"><p>No ordered list</p></nav></body></html>';

$root = sys_get_temp_dir() . '/free-library-toc-' . bin2hex( random_bytes( 5 ) );
mkdir( $root, 0777, true );
$epub3_path = $root . '/epub3.epub';
$epub2_path = $root . '/epub2.epub';
$fallback_path = $root . '/fallback.epub';
toc_extractor_archive( $epub3_path, $epub3_opf, array( 'OEBPS/nav/nav.xhtml' => $epub3_nav, 'OEBPS/Text/chapter.xhtml' => '<html/>', 'OEBPS/Text/other.xhtml' => '<html/>' ) );
toc_extractor_archive( $epub2_path, $epub2_opf, array( 'OEBPS/toc.ncx' => $epub2_ncx, 'OEBPS/Text/chapter.xhtml' => '<html/>' ) );
toc_extractor_archive( $fallback_path, $fallback_opf, array( 'OEBPS/nav/nav.xhtml' => $fallback_nav, 'OEBPS/toc.ncx' => $epub2_ncx, 'OEBPS/Text/chapter.xhtml' => '<html/>' ) );

$epub3 = Free_Library_EPUB_Extractor::extract( $epub3_path );
toc_extractor_assert( 'partial' === $epub3['toc']['status'], 'Malformed EPUB3 leaves produce a partial TOC result.' );
toc_extractor_assert( 'epub3_nav' === $epub3['toc']['source_kind'] && 2 === count( $epub3['toc']['entries'] ), 'EPUB3 navigation takes precedence and preserves valid group and child entries.' );
toc_extractor_assert( 'Chapter' === $epub3['toc']['entries'][0]['label'], 'An invalid EPUB3 parent target is dropped while its valid child is retained.' );
toc_extractor_assert( 'Text/chapter.xhtml?view=1#part' === $epub3['toc']['entries'][0]['target']['href'], 'EPUB3 hrefs resolve to the safe manifest path relative to the OPF and retain query/fragment.' );
toc_extractor_assert( 'Grouped section' === $epub3['toc']['entries'][1]['label'] && null === $epub3['toc']['entries'][1]['target'], 'EPUB3 image-alt-only group labels are extracted without a target.' );

$epub2 = Free_Library_EPUB_Extractor::extract( $epub2_path );
toc_extractor_assert( 'complete' === $epub2['toc']['status'] && 'epub2_ncx' === $epub2['toc']['source_kind'], 'EPUB2 NCX navigation is extracted as a complete TOC.' );
toc_extractor_assert( 1 === count( $epub2['toc']['entries'] ) && 1 === count( $epub2['toc']['entries'][0]['children'] ), 'EPUB2 direct navPoint hierarchy is preserved.' );
toc_extractor_assert( 'Text/chapter.xhtml#child' === $epub2['toc']['entries'][0]['children'][0]['target']['href'], 'EPUB2 NCX targets resolve to the safe manifest path and retain fragments.' );

$fallback = Free_Library_EPUB_Extractor::extract( $fallback_path );
$fallback_warning_codes = array_map( static function( array $warning ): string { return $warning['code']; }, $fallback['toc']['warnings'] );
toc_extractor_assert( 'epub2_ncx' === $fallback['toc']['source_kind'] && in_array( 'epub3_nav_unusable', $fallback_warning_codes, true ), 'A declared unusable EPUB3 navigation falls back to usable NCX navigation.' );

foreach ( array( $epub3_path, $epub2_path, $fallback_path ) as $path ) @unlink( $path );
@rmdir( $root );
echo "Version TOC extractor tests passed.\n";

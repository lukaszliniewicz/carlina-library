<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'MB_IN_BYTES', 1048576 );

class WP_Error {
    private $code;
    private $message;
    public function __construct( $code = '', $message = '' ) { $this->code = $code; $this->message = $message; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $message ) { return $message; }
function apply_filters( $hook, $value ) { return $value; }

$using_fake_zip = ! class_exists( 'ZipArchive' );
$has_full_cover_decoder = function_exists( 'imagecreatefromstring' );
if ( $using_fake_zip ) {
    class ZipArchive {
        const CHECKCONS = 4;
        const FL_UNCHANGED = 8;
        public $numFiles = 0;
        private $entries = array();
        public function open( $path, $flags = 0 ) {
            $this->entries = $GLOBALS['fl_epub_fixtures'][ $path ] ?? array();
            $this->numFiles = count( $this->entries );
            return $this->numFiles ? true : 9;
        }
        public function statIndex( $index, $flags = 0 ) { return $this->entries[ $index ] ?? false; }
        public function getFromIndex( $index, $length = 0, $flags = 0 ) { return substr( (string) ( $this->entries[ $index ]['content'] ?? '' ), 0, $length ?: null ); }
        public function getExternalAttributesIndex( $index, &$opsys, &$attributes, $flags = 0 ) { $opsys = 3; $attributes = 0; return true; }
        public function close() { return true; }
    }
}

function fl_epub_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

function fl_epub_fixture_entries( $content_name = 'OEBPS/chapter.xhtml', $expanded = 120, $compressed = 80 ) {
    return array(
        array( 'name' => 'mimetype', 'size' => 20, 'comp_size' => 20, 'comp_method' => 0, 'content' => 'application/epub+zip' ),
        array( 'name' => 'META-INF/container.xml', 'size' => 80, 'comp_size' => 60, 'comp_method' => 8, 'content' => '<container />' ),
        array( 'name' => $content_name, 'size' => $expanded, 'comp_size' => $compressed, 'comp_method' => 8, 'content' => '<html />' ),
    );
}

function fl_epub_package_entries( array $resources ) {
    $entries = array(
        array( 'name' => 'mimetype', 'size' => 20, 'comp_size' => 20, 'comp_method' => 0, 'content' => 'application/epub+zip' ),
    );
    foreach ( $resources as $name => $content ) {
        $entries[] = array(
            'name' => $name,
            'size' => strlen( $content ),
            'comp_size' => max( 1, (int) ceil( strlen( $content ) / 2 ) ),
            'comp_method' => 8,
            'content' => $content,
        );
    }
    return $entries;
}

function fl_epub_custom_mimetype_entries( array $resources, $mimetype_content, $mimetype_first = true, $mimetype_compression = 0 ) {
    $mimetype = array(
        'name' => 'mimetype',
        'size' => strlen( $mimetype_content ),
        'comp_size' => 0 === $mimetype_compression ? strlen( $mimetype_content ) : max( 1, (int) ceil( strlen( $mimetype_content ) / 2 ) ),
        'comp_method' => $mimetype_compression,
        'content' => $mimetype_content,
    );
    $resource_entries = array();
    foreach ( $resources as $name => $content ) {
        $resource_entries[] = array(
            'name' => $name,
            'size' => strlen( $content ),
            'comp_size' => max( 1, (int) ceil( strlen( $content ) / 2 ) ),
            'comp_method' => 8,
            'content' => $content,
        );
    }
    return $mimetype_first ? array_merge( array( $mimetype ), $resource_entries ) : array_merge( $resource_entries, array( $mimetype ) );
}

function fl_epub_many_entries( $count ) {
    $entries = array(
        array( 'name' => 'mimetype', 'size' => 20, 'comp_size' => 20, 'comp_method' => 0, 'content' => 'application/epub+zip' ),
        array( 'name' => 'META-INF/container.xml', 'size' => 12, 'comp_size' => 12, 'comp_method' => 0, 'content' => '<container />' ),
    );
    for ( $index = count( $entries ); $index < $count; $index++ ) {
        $entries[] = array( 'name' => 'OEBPS/' . $index . '.xhtml', 'size' => 1, 'comp_size' => 1, 'comp_method' => 8, 'content' => 'x' );
    }
    return $entries;
}

function fl_epub_warning_codes( array $result ) {
    return array_map( static function( $warning ) { return $warning['code']; }, $result['warnings'] );
}

if ( ! class_exists( 'Free_Library_Local_Storage' ) ) {
    class Free_Library_Local_Storage {
        public static $files = array();

		/**
		 * Selected synthetic storage exception stage.
		 *
		 * @var string
		 */
		public $fault = '';

		/**
		 * Exact temporary path received from the extractor.
		 *
		 * @var string|null
		 */
		public $seen_temporary = null;

		/**
		 * Exact destination created by the synthetic copy, if any.
		 *
		 * @var string|null
		 */
		public $created_destination = null;

        public function get_temp_dir() { return 'temp/'; }

		/**
		 * Copy the owned preview, optionally throwing before or after that copy.
		 *
		 * @param array<string,mixed> $file Synthetic upload descriptor.
		 * @param mixed               $folder Unused destination folder.
		 * @param mixed               $filename Requested fixture filename.
		 * @param mixed               $visibility Unused visibility setting.
		 * @return string|WP_Error Stored reference or the existing copy failure.
		 * @throws RuntimeException For the selected synthetic storage fault.
		 */
		public function upload_file( $file, $folder = null, $filename = null, $visibility = 'public' ) {
			$this->seen_temporary = $file['tmp_name'];
			if ( 'before_upload' === $this->fault ) {
				throw new RuntimeException( 'Synthetic EPUB cover storage exception.' );
			}
			$target = sys_get_temp_dir() . '/free-library-epub-cover-' . bin2hex( random_bytes( 5 ) ) . '-' . basename( (string) $filename );
			if ( ! copy( $file['tmp_name'], $target ) ) {
				return new WP_Error( 'cover_copy_failed', 'Could not save fixture cover.' );
			}
			self::$files[]             = $target;
			$this->created_destination = $target;
			if ( 'after_upload' === $this->fault ) {
				throw new RuntimeException( 'Synthetic EPUB cover storage exception.' );
			}
			return 'free-library/temp/' . basename( $target );
		}
        public function get_url( $reference ) { return 'https://example.test/uploads/' . ltrim( $reference, '/' ); }
    }
}

$root = sys_get_temp_dir() . '/free-library-epub-' . bin2hex( random_bytes( 5 ) );
mkdir( $root, 0777, true );
$valid_path = $root . '/valid.epub';
$bomb_path = $root . '/bomb.epub';
$traversal_path = $root . '/traversal.epub';
$epub3_path = $root . '/epub3.epub';
$epub2_path = $root . '/epub2.epub';
$partial_path = $root . '/partial.epub';
$malformed_opf_path = $root . '/malformed-opf.epub';
$malformed_container_path = $root . '/malformed-container.epub';
$unsafe_cover_path = $root . '/unsafe-cover.epub';
$encrypted_cover_path = $root . '/encrypted-cover.epub';
$invalid_isbn_path = $root . '/invalid-isbn.epub';
$invalid_isbn13_prefix_path = $root . '/invalid-isbn13-prefix.epub';
$isbn10_x_path = $root . '/isbn10-x.epub';
$unique_priority_path = $root . '/unique-priority.epub';
$unique_uuid_path = $root . '/unique-uuid.epub';
$safe_parent_cover_path = $root . '/safe-parent-cover.epub';
$escaping_parent_cover_path = $root . '/escaping-parent-cover.epub';
$container_case_path = $root . '/container-case.epub';
$mimetype_compat_path = $root . '/mimetype-compat.epub';
$mimetype_whitespace_path = $root . '/mimetype-whitespace.epub';
$guide_doctype_path = $root . '/guide-doctype.epub';
$guide_entity_path = $root . '/guide-entity.epub';
$extreme_cover_path = $root . '/extreme-cover.epub';
$truncated_cover_path = $root . '/truncated-cover.epub';
$entry_limit_accept_path = $root . '/entry-limit-accept.epub';
$entry_limit_reject_path = $root . '/entry-limit-reject.epub';
$unsupported_compression_path = $root . '/unsupported-compression.epub';
$symlink_path                 = $root . '/symlink.epub';

$container = '<container xmlns="urn:oasis:names:tc:opendocument:xmlns:container" version="1.0"><rootfiles><rootfile full-path="EPUB/package.opf" media-type="application/oebps-package+xml"/></rootfiles></container>';
$gif = base64_decode( 'R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==' );
$epub3_opf = '<package xmlns="http://www.idpf.org/2007/opf" version="3.0" unique-identifier="book-id" xmlns:dc="http://purl.org/dc/elements/1.1/"><metadata><dc:identifier id="book-id">urn:uuid:test-book</dc:identifier><dc:identifier id="isbn">978-0-306-40615-7</dc:identifier><meta refines="#isbn" property="identifier-type" scheme="onix:codelist5">15</meta><dc:title>  EPUB   Three Title </dc:title><dc:language>en</dc:language><dc:creator id="creator-one">Ada Author</dc:creator><meta refines="#creator-one" property="role" scheme="marc:relators">aut</meta><meta refines="#creator-one" property="file-as">Author, Ada</meta><dc:creator id="creator-two">Bea Editor</dc:creator><meta refines="#creator-two" property="role" scheme="marc:relators">edt</meta><dc:publisher>Example Press</dc:publisher><dc:date>2026-01-01</dc:date><dc:description> A  safe   EPUB. </dc:description></metadata><manifest><item id="cover" href="images/cover.gif" media-type="image/gif" properties="cover-image"/></manifest><spine/></package>';
$epub2_opf = '<package xmlns="http://www.idpf.org/2007/opf" version="2.0" unique-identifier="book-id" xmlns:dc="http://purl.org/dc/elements/1.1/"><metadata><dc:identifier id="book-id" opf:scheme="ISBN" xmlns:opf="http://www.idpf.org/2007/opf">0-306-40615-2</dc:identifier><dc:title>EPUB Two Title</dc:title><dc:language>en</dc:language><dc:creator opf:role="aut" opf:file-as="Writer, Two" xmlns:opf="http://www.idpf.org/2007/opf">Two Writer</dc:creator><dc:publisher>Example Press</dc:publisher><dc:date>2000</dc:date><dc:description>Legacy metadata.</dc:description><meta name="cover" content="cover-art"/></metadata><manifest><item id="cover-art" href="Images/cover.gif" media-type="image/gif"/></manifest><spine/></package>';
$partial_opf = '<package xmlns="http://www.idpf.org/2007/opf" version="3.0"><metadata/></package>';
$unsafe_cover_opf = '<package xmlns="http://www.idpf.org/2007/opf" version="3.0" xmlns:dc="http://purl.org/dc/elements/1.1/"><metadata><dc:identifier>urn:uuid:unsafe</dc:identifier><dc:title>Unsafe cover</dc:title><dc:language>en</dc:language><dc:creator>Author</dc:creator><dc:publisher>Publisher</dc:publisher><dc:date>2026</dc:date><dc:description>Description</dc:description></metadata><manifest><item id="cover" href="../../outside.gif" media-type="image/gif" properties="cover-image"/></manifest></package>';
$encrypted_cover_opf = str_replace( 'Unsafe cover', 'Encrypted cover', str_replace( '../../outside.gif', 'images/cover.gif', $unsafe_cover_opf ) );
$invalid_isbn_opf = str_replace( 'urn:uuid:unsafe', '978-0-306-40615-8', str_replace( '<dc:identifier>', '<dc:identifier id="isbn">', str_replace( '</dc:identifier>', '</dc:identifier><meta refines="#isbn" property="identifier-type" scheme="onix:codelist5">15</meta>', $unsafe_cover_opf ) ) );
$isbn10_x_opf = str_replace( '0-306-40615-2', '0-8044-2957-X', $epub2_opf );
$unique_priority_opf = '<package xmlns="http://www.idpf.org/2007/opf" version="3.0" unique-identifier="preferred" xmlns:dc="http://purl.org/dc/elements/1.1/"><metadata><dc:identifier id="preferred">0-8044-2957-X</dc:identifier><dc:identifier id="explicit">978-0-306-40615-7</dc:identifier><meta refines="#explicit" property="identifier-type" scheme="onix:codelist5">15</meta><dc:title>Unique ISBN first</dc:title><dc:language>en</dc:language><dc:creator>Author</dc:creator><dc:publisher>Publisher</dc:publisher><dc:date>2026</dc:date><dc:description>Description</dc:description></metadata></package>';
$unique_uuid_opf = '<package xmlns="http://www.idpf.org/2007/opf" version="3.0" unique-identifier="uuid" xmlns:dc="http://purl.org/dc/elements/1.1/"><metadata><dc:identifier id="uuid">urn:uuid:non-isbn</dc:identifier><dc:identifier id="explicit">978-0-306-40615-7</dc:identifier><meta refines="#explicit" property="identifier-type" scheme="onix:codelist5">15</meta><dc:title>UUID falls through</dc:title><dc:language>en</dc:language><dc:creator>Author</dc:creator><dc:publisher>Publisher</dc:publisher><dc:date>2026</dc:date><dc:description>Description</dc:description></metadata></package>';
$invalid_isbn13_prefix_opf = str_replace( '978-0-306-40615-7', '9770306406158', $unique_uuid_opf );
$safe_parent_cover_opf = str_replace( '../../outside.gif', '../Images/cover.gif', $unsafe_cover_opf );
$escaping_parent_cover_opf = str_replace( '../../outside.gif', '../../Images/cover.gif', $unsafe_cover_opf );
$guide_opf = '<package xmlns="http://www.idpf.org/2007/opf" version="2.0" unique-identifier="book-id" xmlns:dc="http://purl.org/dc/elements/1.1/"><metadata><dc:identifier id="book-id">urn:uuid:guide</dc:identifier><dc:title>Guide cover</dc:title><dc:language>en</dc:language><dc:creator>Author</dc:creator><dc:publisher>Publisher</dc:publisher><dc:date>2026</dc:date><dc:description>Description</dc:description></metadata><manifest><item id="guide" href="text/cover.xhtml" media-type="application/xhtml+xml"/><item id="image" href="images/asset.gif" media-type="image/gif"/></manifest><spine/><guide><reference type="cover" href="text/cover.xhtml"/></guide></package>';
$guide_doctype_xhtml = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.1//EN" "http://www.w3.org/TR/xhtml11/DTD/xhtml11.dtd"><html xmlns="http://www.w3.org/1999/xhtml"><body><img src="../images/asset.gif" alt="Cover"/></body></html>';
$guide_entity_xhtml = '<!DOCTYPE html [<!ENTITY unsafe "blocked">]><html xmlns="http://www.w3.org/1999/xhtml"><body><img src="../images/asset.gif" alt="Cover"/></body></html>';
$extreme_cover_opf = str_replace( '../../outside.gif', 'images/extreme.png', $unsafe_cover_opf );
$truncated_cover_opf = str_replace( '../../outside.gif', 'images/truncated.png', $unsafe_cover_opf );
$extreme_png_header = "\x89PNG\r\n\x1A\n" . pack( 'N', 13 ) . 'IHDR' . pack( 'N', 50000 ) . pack( 'N', 50000 ) . "\x08\x02\x00\x00\x00";
$truncated_png_header = "\x89PNG\r\n\x1A\n";

if ( $using_fake_zip ) {
    foreach ( array( $valid_path, $bomb_path, $traversal_path, $epub3_path, $epub2_path, $partial_path, $malformed_opf_path, $malformed_container_path, $unsafe_cover_path, $encrypted_cover_path, $invalid_isbn_path, $invalid_isbn13_prefix_path, $isbn10_x_path, $unique_priority_path, $unique_uuid_path, $safe_parent_cover_path, $escaping_parent_cover_path, $container_case_path, $mimetype_compat_path, $mimetype_whitespace_path, $guide_doctype_path, $guide_entity_path, $extreme_cover_path, $truncated_cover_path, $entry_limit_accept_path, $entry_limit_reject_path, $unsupported_compression_path ) as $path ) file_put_contents( $path, 'fixture' );
    $GLOBALS['fl_epub_fixtures'] = array(
        $valid_path => fl_epub_fixture_entries(),
        $bomb_path => fl_epub_fixture_entries( 'OEBPS/bomb.xhtml', 2000000, 1 ),
        $traversal_path => fl_epub_fixture_entries( '../outside.xhtml' ),
        $epub3_path => fl_epub_package_entries( array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $epub3_opf, 'EPUB/images/cover.gif' => $gif ) ),
        $epub2_path => fl_epub_package_entries( array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $epub2_opf, 'EPUB/Images/cover.gif' => $gif ) ),
        $partial_path => fl_epub_package_entries( array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $partial_opf ) ),
        $malformed_opf_path => fl_epub_package_entries( array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => '<package' ) ),
        $malformed_container_path => fl_epub_package_entries( array( 'META-INF/container.xml' => '<container' ) ),
        $unsafe_cover_path => fl_epub_package_entries( array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $unsafe_cover_opf ) ),
        $encrypted_cover_path => fl_epub_package_entries( array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $encrypted_cover_opf, 'EPUB/images/cover.gif' => $gif, 'META-INF/encryption.xml' => '<encryption xmlns="http://www.w3.org/2001/04/xmlenc#"><EncryptedData><CipherData><CipherReference URI="EPUB/images/cover.gif"/></CipherData></EncryptedData></encryption>' ) ),
        $invalid_isbn_path => fl_epub_package_entries( array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $invalid_isbn_opf ) ),
        $invalid_isbn13_prefix_path => fl_epub_package_entries( array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $invalid_isbn13_prefix_opf ) ),
        $isbn10_x_path => fl_epub_package_entries( array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $isbn10_x_opf, 'EPUB/Images/cover.gif' => $gif ) ),
        $unique_priority_path => fl_epub_package_entries( array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $unique_priority_opf ) ),
        $unique_uuid_path => fl_epub_package_entries( array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $unique_uuid_opf ) ),
        $safe_parent_cover_path => fl_epub_package_entries( array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $safe_parent_cover_opf, 'Images/cover.gif' => $gif ) ),
        $escaping_parent_cover_path => fl_epub_package_entries( array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $escaping_parent_cover_opf, 'Images/cover.gif' => $gif ) ),
        $container_case_path => fl_epub_package_entries( array( 'META-INF/CONTAINER.XML' => $container, 'EPUB/package.opf' => $epub3_opf, 'EPUB/images/cover.gif' => $gif ) ),
        $mimetype_compat_path => fl_epub_custom_mimetype_entries( array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $epub3_opf, 'EPUB/images/cover.gif' => $gif ), 'application/epub+zip', false, 8 ),
        $mimetype_whitespace_path => fl_epub_custom_mimetype_entries( array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $epub3_opf, 'EPUB/images/cover.gif' => $gif ), "application/epub+zip\n", true, 0 ),
        $guide_doctype_path => fl_epub_package_entries( array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $guide_opf, 'EPUB/text/cover.xhtml' => $guide_doctype_xhtml, 'EPUB/images/asset.gif' => $gif ) ),
        $guide_entity_path => fl_epub_package_entries( array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $guide_opf, 'EPUB/text/cover.xhtml' => $guide_entity_xhtml, 'EPUB/images/asset.gif' => $gif ) ),
        $extreme_cover_path => fl_epub_package_entries( array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $extreme_cover_opf, 'EPUB/images/extreme.png' => $extreme_png_header ) ),
        $truncated_cover_path => fl_epub_package_entries( array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $truncated_cover_opf, 'EPUB/images/truncated.png' => $truncated_png_header ) ),
        $entry_limit_accept_path => fl_epub_many_entries( 3000 ),
        $entry_limit_reject_path => fl_epub_many_entries( 3001 ),
        $unsupported_compression_path => fl_epub_custom_mimetype_entries( array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $epub3_opf ), 'application/epub+zip', true, 12 ),
    );
} else {
    $make_archive = static function( $path, $entry_name, $content ) {
        $zip = new ZipArchive();
        $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE );
        $zip->addFromString( 'mimetype', 'application/epub+zip' );
        $zip->setCompressionName( 'mimetype', ZipArchive::CM_STORE );
        $zip->addFromString( 'META-INF/container.xml', '<container />' );
        $zip->addFromString( $entry_name, $content );
        $zip->close();
    };
    $make_archive( $valid_path, 'OEBPS/chapter.xhtml', '<html><body>Safe</body></html>' );
    $make_archive( $bomb_path, 'OEBPS/bomb.xhtml', str_repeat( 'A', 2000000 ) );
    $make_archive( $traversal_path, '../outside.xhtml', '<html />' );
    $make_epub = static function( $path, array $resources ) {
        $zip = new ZipArchive();
        $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE );
        $zip->addFromString( 'mimetype', 'application/epub+zip' );
        $zip->setCompressionName( 'mimetype', ZipArchive::CM_STORE );
        foreach ( $resources as $name => $content ) $zip->addFromString( $name, $content );
        $zip->close();
    };
    $make_epub_with_mimetype = static function( $path, array $resources, $mimetype_content, $mimetype_first, $mimetype_compressed ) {
        $zip = new ZipArchive();
        $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE );
        if ( $mimetype_first ) {
            $zip->addFromString( 'mimetype', $mimetype_content );
            $zip->setCompressionName( 'mimetype', $mimetype_compressed ? ZipArchive::CM_DEFLATE : ZipArchive::CM_STORE );
        }
        foreach ( $resources as $name => $content ) $zip->addFromString( $name, $content );
        if ( ! $mimetype_first ) {
            $zip->addFromString( 'mimetype', $mimetype_content );
            $zip->setCompressionName( 'mimetype', $mimetype_compressed ? ZipArchive::CM_DEFLATE : ZipArchive::CM_STORE );
        }
        $zip->close();
    };
    $make_epub( $epub3_path, array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $epub3_opf, 'EPUB/images/cover.gif' => $gif ) );
    $make_epub( $epub2_path, array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $epub2_opf, 'EPUB/Images/cover.gif' => $gif ) );
    $make_epub( $partial_path, array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $partial_opf ) );
    $make_epub( $malformed_opf_path, array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => '<package' ) );
    $make_epub( $malformed_container_path, array( 'META-INF/container.xml' => '<container' ) );
    $make_epub( $unsafe_cover_path, array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $unsafe_cover_opf ) );
    $make_epub( $encrypted_cover_path, array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $encrypted_cover_opf, 'EPUB/images/cover.gif' => $gif, 'META-INF/encryption.xml' => '<encryption xmlns="http://www.w3.org/2001/04/xmlenc#"><EncryptedData><CipherData><CipherReference URI="EPUB/images/cover.gif"/></CipherData></EncryptedData></encryption>' ) );
    $make_epub( $invalid_isbn_path, array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $invalid_isbn_opf ) );
    $make_epub( $invalid_isbn13_prefix_path, array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $invalid_isbn13_prefix_opf ) );
    $make_epub( $isbn10_x_path, array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $isbn10_x_opf, 'EPUB/Images/cover.gif' => $gif ) );
    $make_epub( $unique_priority_path, array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $unique_priority_opf ) );
    $make_epub( $unique_uuid_path, array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $unique_uuid_opf ) );
    $make_epub( $safe_parent_cover_path, array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $safe_parent_cover_opf, 'Images/cover.gif' => $gif ) );
    $make_epub( $escaping_parent_cover_path, array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $escaping_parent_cover_opf, 'Images/cover.gif' => $gif ) );
    $make_epub( $container_case_path, array( 'META-INF/CONTAINER.XML' => $container, 'EPUB/package.opf' => $epub3_opf, 'EPUB/images/cover.gif' => $gif ) );
    $make_epub_with_mimetype( $mimetype_compat_path, array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $epub3_opf, 'EPUB/images/cover.gif' => $gif ), 'application/epub+zip', false, true );
    $make_epub_with_mimetype( $mimetype_whitespace_path, array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $epub3_opf, 'EPUB/images/cover.gif' => $gif ), "application/epub+zip\n", true, false );
    $make_epub( $guide_doctype_path, array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $guide_opf, 'EPUB/text/cover.xhtml' => $guide_doctype_xhtml, 'EPUB/images/asset.gif' => $gif ) );
    $make_epub( $guide_entity_path, array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $guide_opf, 'EPUB/text/cover.xhtml' => $guide_entity_xhtml, 'EPUB/images/asset.gif' => $gif ) );
    $make_epub( $extreme_cover_path, array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $extreme_cover_opf, 'EPUB/images/extreme.png' => $extreme_png_header ) );
    $make_epub( $truncated_cover_path, array( 'META-INF/container.xml' => $container, 'EPUB/package.opf' => $truncated_cover_opf, 'EPUB/images/truncated.png' => $truncated_png_header ) );
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-epub-validator.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-epub-extractor.php';

$invalid_type = Free_Library_EPUB_Validator::validate( array() );
fl_epub_assert( is_wp_error( $invalid_type ) && 'epub_not_readable' === $invalid_type->get_error_code(), 'A non-path validator input must fail closed.' );
$invalid_extraction = Free_Library_EPUB_Extractor::extract( array() );
fl_epub_assert( 'unavailable' === $invalid_extraction['status'] && in_array( 'epub_not_readable', fl_epub_warning_codes( $invalid_extraction ), true ), 'A non-path extractor input must remain an unavailable advisory result.' );
fl_epub_assert( true === Free_Library_EPUB_Validator::validate( $valid_path ), 'A bounded, structurally valid EPUB should pass.' );
$bomb = Free_Library_EPUB_Validator::validate( $bomb_path );
fl_epub_assert( is_wp_error( $bomb ) && 'epub_compression_ratio_limit' === $bomb->get_error_code(), 'A high-ratio compressed entry must be rejected.' );
$traversal = Free_Library_EPUB_Validator::validate( $traversal_path );
fl_epub_assert( is_wp_error( $traversal ) && 'unsafe_epub_path' === $traversal->get_error_code(), 'Archive path traversal must be rejected.' );

if ( ! $using_fake_zip ) {
	fl_epub_assert( copy( $valid_path, $symlink_path ), 'The native symbolic-link fixture can copy the valid archive.' );
	$symlink_archive = new ZipArchive();
	fl_epub_assert( true === $symlink_archive->open( $symlink_path ), 'The native symbolic-link fixture can open its owned archive.' );
	fl_epub_assert(
		$symlink_archive->setExternalAttributesName( 'OEBPS/chapter.xhtml', ZipArchive::OPSYS_UNIX, 0120777 << 16 ),
		'The native fixture can mark a ZIP entry as a Unix symbolic link without creating a filesystem link.'
	);
	fl_epub_assert( $symlink_archive->close(), 'The native symbolic-link fixture can close its owned archive.' );
	$symlink_hash = hash_file( 'sha256', $symlink_path );
	$symlink      = Free_Library_EPUB_Validator::validate( $symlink_path );
	fl_epub_assert(
		is_wp_error( $symlink ) && 'epub_symlink_forbidden' === $symlink->get_error_code(),
		'Native ZIP external attributes must reject symbolic-link entries.'
	);
	fl_epub_assert(
		hash_file( 'sha256', $symlink_path ) === $symlink_hash,
		'Archive admission must preserve the rejected EPUB bytes.'
	);
}

fl_epub_assert( true === Free_Library_EPUB_Validator::validate( $epub3_path ), 'A standards-compliant EPUB 3 fixture should pass validation before extraction.' );
$epub3 = Free_Library_EPUB_Extractor::extract( $epub3_path );
fl_epub_assert( ( $has_full_cover_decoder ? 'complete' : 'partial' ) === $epub3['status'], 'Complete EPUB 3 metadata should be complete only when a safe full image decoder can validate its cover.' );
fl_epub_assert( 'EPUB Three Title' === $epub3['metadata']['title'], 'EPUB 3 title whitespace should collapse.' );
fl_epub_assert( 2 === count( $epub3['metadata']['authors'] ) && 'aut' === $epub3['metadata']['authors'][0]['role'] && 'Author, Ada' === $epub3['metadata']['authors'][0]['file_as'], 'EPUB 3 creator refinements should preserve role, file-as, and document order.' );
fl_epub_assert( '9780306406157' === $epub3['metadata']['isbn'], 'ONIX identifier-type 15 should select and validate an ISBN-13.' );
if ( $has_full_cover_decoder ) {
    fl_epub_assert( ! empty( $epub3['cover']['id'] ) && ! empty( $epub3['cover']['url'] ) && ! empty( $epub3['cover']['path'] ), 'EPUB 3 cover-image should materialize one preview in the normal response shape.' );
} else {
    fl_epub_assert( empty( $epub3['cover'] ) && in_array( 'cover_decoder_unavailable', fl_epub_warning_codes( $epub3 ), true ), 'Without a full raster decoder, an EPUB cover must not be accepted from its header alone.' );
}

$epub2 = Free_Library_EPUB_Extractor::extract( $epub2_path );
fl_epub_assert( '0306406152' === $epub2['metadata']['isbn'] && 'aut' === $epub2['metadata']['authors'][0]['role'], 'EPUB 2 OPF scheme and creator attributes should be extracted.' );
fl_epub_assert( $has_full_cover_decoder ? ! empty( $epub2['cover'] ) : empty( $epub2['cover'] ), 'EPUB 2 meta name=cover should require a safe full raster decode.' );

$partial = Free_Library_EPUB_Extractor::extract( $partial_path );
fl_epub_assert( 'partial' === $partial['status'] && '' === $partial['metadata']['title'] && in_array( 'missing_title', fl_epub_warning_codes( $partial ), true ), 'Missing package metadata should be non-fatal and machine-readable.' );

$malformed_opf = Free_Library_EPUB_Extractor::extract( $malformed_opf_path );
fl_epub_assert( 'unavailable' === $malformed_opf['status'] && in_array( 'package_xml_invalid', fl_epub_warning_codes( $malformed_opf ), true ), 'Malformed OPF should not reject the archive but should make extraction unavailable.' );
$malformed_container = Free_Library_EPUB_Extractor::extract( $malformed_container_path );
fl_epub_assert( 'unavailable' === $malformed_container['status'] && in_array( 'container_xml_invalid', fl_epub_warning_codes( $malformed_container ), true ), 'Malformed container XML should make extraction unavailable without throwing.' );

$unsafe_cover = Free_Library_EPUB_Extractor::extract( $unsafe_cover_path );
fl_epub_assert( empty( $unsafe_cover['cover'] ) && in_array( 'unsafe_resource_reference', fl_epub_warning_codes( $unsafe_cover ), true ), 'Unsafe cover paths must not escape the archive.' );
$encrypted_cover = Free_Library_EPUB_Extractor::extract( $encrypted_cover_path );
fl_epub_assert( empty( $encrypted_cover['cover'] ) && in_array( 'encrypted_cover_resource', fl_epub_warning_codes( $encrypted_cover ), true ), 'Encrypted cover resources must not be materialized.' );
$invalid_isbn = Free_Library_EPUB_Extractor::extract( $invalid_isbn_path );
fl_epub_assert( '' === $invalid_isbn['metadata']['isbn'] && in_array( 'invalid_isbn_checksum', fl_epub_warning_codes( $invalid_isbn ), true ), 'Explicit ISBN values with invalid checksums must not be accepted.' );
$invalid_isbn13_prefix = Free_Library_EPUB_Extractor::extract( $invalid_isbn13_prefix_path );
fl_epub_assert( '' === $invalid_isbn13_prefix['metadata']['isbn'] && in_array( 'invalid_isbn_checksum', fl_epub_warning_codes( $invalid_isbn13_prefix ), true ), 'Checksum-valid thirteen-digit values outside ISBN prefixes 978 and 979 must not be accepted as ISBNs.' );

$isbn10_x = Free_Library_EPUB_Extractor::extract( $isbn10_x_path );
fl_epub_assert( '080442957X' === $isbn10_x['metadata']['isbn'], 'A valid ISBN-10 X check digit should be accepted.' );
$unique_priority = Free_Library_EPUB_Extractor::extract( $unique_priority_path );
fl_epub_assert( '080442957X' === $unique_priority['metadata']['isbn'], 'A valid ISBN unique-identifier should take priority over a later explicit ISBN identifier.' );
$unique_uuid = Free_Library_EPUB_Extractor::extract( $unique_uuid_path );
fl_epub_assert( '9780306406157' === $unique_uuid['metadata']['isbn'] && ! in_array( 'invalid_isbn_checksum', fl_epub_warning_codes( $unique_uuid ), true ), 'A non-ISBN UUID unique identifier should fall through to an explicit ISBN without an invalid-ISBN warning.' );

$safe_parent_cover = Free_Library_EPUB_Extractor::extract( $safe_parent_cover_path );
fl_epub_assert( ( $has_full_cover_decoder ? ! empty( $safe_parent_cover['cover'] ) : empty( $safe_parent_cover['cover'] ) ) && ! in_array( 'unsafe_resource_reference', fl_epub_warning_codes( $safe_parent_cover ), true ), 'A safe parent-relative manifest resource should resolve within the EPUB archive root before raster validation.' );
$escaping_parent_cover = Free_Library_EPUB_Extractor::extract( $escaping_parent_cover_path );
fl_epub_assert( empty( $escaping_parent_cover['cover'] ) && in_array( 'unsafe_resource_reference', fl_epub_warning_codes( $escaping_parent_cover ), true ), 'A parent-relative resource escaping the EPUB archive root must be rejected.' );
fl_epub_assert( true === Free_Library_EPUB_Validator::validate( $container_case_path ), 'A non-standard but case-insensitive container path should remain a validator-compatible EPUB.' );
$container_case = Free_Library_EPUB_Extractor::extract( $container_case_path );
fl_epub_assert( 'partial' === $container_case['status'] && 'EPUB Three Title' === $container_case['metadata']['title'] && in_array( 'container_path_case_fallback', fl_epub_warning_codes( $container_case ), true ), 'A non-standard container path casing should extract with a machine-readable compatibility warning.' );

fl_epub_assert( true === Free_Library_EPUB_Validator::validate( $mimetype_compat_path ), 'A valid mimetype entry should be accepted even when it is not first and is compressed.' );
$mimetype_compat = Free_Library_EPUB_Extractor::extract( $mimetype_compat_path );
fl_epub_assert( 'partial' === $mimetype_compat['status'] && in_array( 'mimetype_not_first', fl_epub_warning_codes( $mimetype_compat ), true ) && in_array( 'mimetype_compressed', fl_epub_warning_codes( $mimetype_compat ), true ), 'Non-normative mimetype order and compression should be returned as compatibility warnings.' );
fl_epub_assert( true === Free_Library_EPUB_Validator::validate( $mimetype_whitespace_path ), 'A mimetype entry whose trimmed bytes are exact should remain valid.' );
$mimetype_whitespace = Free_Library_EPUB_Extractor::extract( $mimetype_whitespace_path );
fl_epub_assert( 'partial' === $mimetype_whitespace['status'] && in_array( 'mimetype_whitespace', fl_epub_warning_codes( $mimetype_whitespace ), true ), 'Mimetype whitespace should be surfaced as a compatibility warning.' );

$guide_doctype = Free_Library_EPUB_Extractor::extract( $guide_doctype_path );
fl_epub_assert( ( $has_full_cover_decoder ? ! empty( $guide_doctype['cover'] ) : empty( $guide_doctype['cover'] ) ) && ! in_array( 'guide_cover_xml_entity_forbidden', fl_epub_warning_codes( $guide_doctype ), true ), 'A harmless XHTML DOCTYPE guide should parse without external reads and identify its cover candidate.' );
$guide_entity = Free_Library_EPUB_Extractor::extract( $guide_entity_path );
fl_epub_assert( empty( $guide_entity['cover'] ) && in_array( 'guide_cover_xml_entity_forbidden', fl_epub_warning_codes( $guide_entity ), true ), 'An XML entity declaration in a guide document must be rejected without expansion.' );
$extreme_cover = Free_Library_EPUB_Extractor::extract( $extreme_cover_path );
fl_epub_assert( empty( $extreme_cover['cover'] ) && in_array( 'cover_dimensions_exceeded', fl_epub_warning_codes( $extreme_cover ), true ), 'An extreme-dimension cover must be rejected before any full image decode or preview storage.' );
$truncated_cover = Free_Library_EPUB_Extractor::extract( $truncated_cover_path );
fl_epub_assert( empty( $truncated_cover['cover'] ) && in_array( 'invalid_cover_image', fl_epub_warning_codes( $truncated_cover ), true ), 'A header-only or truncated raster cover must not be materialized.' );

if ( $has_full_cover_decoder ) {
	$archive_hash = hash_file( 'sha256', $epub3_path );
	foreach ( array( 'before_upload', 'after_upload' ) as $storage_fault ) {
		$storage        = new Free_Library_Local_Storage();
		$storage->fault = $storage_fault;
		$caught         = false;
		try {
			Free_Library_EPUB_Extractor::extract( $epub3_path, $storage );
		} catch ( RuntimeException $error ) {
			$caught = 'Synthetic EPUB cover storage exception.' === $error->getMessage();
		}
		$leaked = is_string( $storage->seen_temporary ) && is_file( $storage->seen_temporary );
		// Reap only this fixture's captured temporary if the regression returns.
		if ( $leaked ) {
			unlink( $storage->seen_temporary );
		}
		fl_epub_assert(
			$caught && is_string( $storage->seen_temporary ) && ! $leaked,
			'Storage exceptions propagate after the extractor removes its owned preview temporary.'
		);
		fl_epub_assert(
			hash_file( 'sha256', $epub3_path ) === $archive_hash,
			'A failed cover preview must preserve the input EPUB bytes.'
		);
		fl_epub_assert(
			'before_upload' === $storage_fault ? null === $storage->created_destination : is_string( $storage->created_destination ) && is_file( $storage->created_destination ),
			'A storage exception must retain an uncertain copied destination and never invent one before upload.'
		);
	}
}

if ( $using_fake_zip ) {
    fl_epub_assert( true === Free_Library_EPUB_Validator::validate( $entry_limit_accept_path ), 'The default EPUB entry limit should accept exactly 3000 entries.' );
    $entry_limit_reject = Free_Library_EPUB_Validator::validate( $entry_limit_reject_path );
    fl_epub_assert( is_wp_error( $entry_limit_reject ) && 'epub_entry_limit' === $entry_limit_reject->get_error_code(), 'The default EPUB entry limit should reject more than 3000 entries.' );
    $unsupported_compression = Free_Library_EPUB_Validator::validate( $unsupported_compression_path );
    fl_epub_assert( is_wp_error( $unsupported_compression ) && 'unsupported_epub_compression' === $unsupported_compression->get_error_code(), 'Only stored and Deflate ZIP entries should be accepted.' );
}

foreach ( array( $valid_path, $bomb_path, $traversal_path, $epub3_path, $epub2_path, $partial_path, $malformed_opf_path, $malformed_container_path, $unsafe_cover_path, $encrypted_cover_path, $invalid_isbn_path, $invalid_isbn13_prefix_path, $isbn10_x_path, $unique_priority_path, $unique_uuid_path, $safe_parent_cover_path, $escaping_parent_cover_path, $container_case_path, $mimetype_compat_path, $mimetype_whitespace_path, $guide_doctype_path, $guide_entity_path, $extreme_cover_path, $truncated_cover_path, $entry_limit_accept_path, $entry_limit_reject_path, $unsupported_compression_path, $symlink_path ) as $path ) @unlink( $path );
foreach ( Free_Library_Local_Storage::$files as $path ) @unlink( $path );
@rmdir( $root );
fwrite( STDOUT, "PASS: Free Library EPUB validator and extractor regression checks\n" );

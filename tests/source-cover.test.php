<?php
/**
 * Contract coverage for the covers of proposed works: the service and its route.
 *
 * Real files in a real folder, read through the production allowlist and reader,
 * on the database double.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );

final class WP_Error {
	public function __construct( public string $code, public string $message = '', public array $data = array() ) {}
}
final class WP_REST_Server {
	const READABLE        = 'GET';
	const CREATABLE       = 'POST';
	public array $headers = array();
	public array $removed = array();
	public function send_header( string $name, string $value ): void {
		$this->headers[ $name ] = $value;
	}
	public function remove_header( string $name ): void {
		$this->removed[] = $name;
	}
}
class WP_REST_Controller {}
final class WP_REST_Response {
	public array $headers = array();
	public function __construct( public mixed $data = null, public int $status = 200 ) {}
	public function header( string $name, string $value ): void {
		$this->headers[ $name ] = $value;
	}
	public function get_status(): int {
		return $this->status;
	}
	public function get_data(): mixed {
		return $this->data;
	}
	public function get_headers(): array {
		return $this->headers;
	}
}
final class WP_REST_Request implements ArrayAccess {
	public function __construct( private string $route, private array $params, private string $method = 'GET' ) {}
	public function get_route(): string {
		return $this->route;
	}
	public function get_method(): string {
		return $this->method;
	}
	public function get_param( string $key ): mixed {
		return $this->params[ $key ] ?? null;
	}
	public function offsetExists( mixed $offset ): bool {
		return isset( $this->params[ $offset ] );
	}
	public function offsetGet( mixed $offset ): mixed {
		return $this->params[ $offset ] ?? null;
	}
	public function offsetSet( mixed $offset, mixed $value ): void {}
	public function offsetUnset( mixed $offset ): void {}
}
final class Free_Library_REST_API {
	public static function instance(): self {
		return new self();
	}
	public function get_namespace(): string {
		return 'free-library/v1';
	}
}

$GLOBALS['routes']  = array();
$GLOBALS['filters'] = array();
$GLOBALS['manager'] = true;

function __( string $text, string $domain = '' ): string {
	return $text;
}
function register_rest_route( string $namespace, string $route, array $definitions ): void {
	$GLOBALS['routes'][ '/' . $namespace . $route ] = $definitions;
}
function add_filter( string $hook, callable $callback, int $priority = 10, int $args = 1 ): void {
	$GLOBALS['filters'][ $hook ] = $callback;
}
function apply_filters( string $hook, mixed $value ): mixed {
	return $value;
}
function is_wp_error( mixed $value ): bool {
	return $value instanceof WP_Error;
}
function is_user_logged_in(): bool {
	return true;
}
function get_current_user_id(): int {
	return 6;
}
function free_library_user_can_manage_sources(): bool {
	return $GLOBALS['manager'];
}

require_once __DIR__ . '/fixtures/source-service-fakes.php';
require_once __DIR__ . '/fixtures/source-store-fake-wpdb.php';
$includes = dirname( __DIR__ ) . '/free-library/includes/';
require_once $includes . 'services/class-free-library-source-cover-service.php';
require_once __DIR__ . '/fixtures/source-local-opener.php';
require_once __DIR__ . '/fixtures/kindle-book.php';
require_once $includes . 'rest-api/class-free-library-rest-source-proposals-controller.php';

function cover_same( mixed $expected, mixed $actual, string $message ): void {
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message} (expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ")\n" );
		exit( 1 );
	}
}

// Temporary files of this run go to a folder of its own. PHP reads TMPDIR once, at the first use.
$root = realpath( getenv( 'TMPDIR' ) ? getenv( 'TMPDIR' ) : '/tmp' ) . '/fl-cover-' . bin2hex( random_bytes( 6 ) );
mkdir( $root . '/books', 0700, true );
mkdir( $root . '/tmp', 0700 );
putenv( "TMPDIR={$root}/tmp" );
register_shutdown_function(
	static function () use ( $root ): void {
		array_map( 'unlink', (array) glob( $root . '/books/*' ) );
		rmdir( $root . '/books' );
		rmdir( $root . '/tmp' );
		rmdir( $root );
	}
);

$picture = static function ( int $width, int $height, string $format = 'png' ): string {
	ob_start();
	( 'image' . $format )( imagecreatetruecolor( $width, $height ) );
	return (string) ob_get_clean();
};
$epub    = static function ( ?string $cover ) use ( $root ): string {
	$path = $root . '/fixture.zip';
	$zip  = new ZipArchive();
	$zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE );
	$zip->addFromString( 'mimetype', 'application/epub+zip' );
	$zip->setCompressionName( 'mimetype', ZipArchive::CM_STORE );
	$zip->addFromString( 'META-INF/container.xml', '<?xml version="1.0"?><container xmlns="urn:oasis:names:tc:opendocument:xmlns:container" version="1.0"><rootfiles><rootfile full-path="package.opf" media-type="application/oebps-package+xml"/></rootfiles></container>' );
	$item = null === $cover ? '' : '<item id="c" href="c.png" media-type="image/png" properties="cover-image"/>';
	$zip->addFromString( 'package.opf', '<?xml version="1.0"?><package xmlns="http://www.idpf.org/2007/opf" version="3.0"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>T</dc:title></metadata><manifest>' . $item . '</manifest><spine/></package>' );
	if ( null !== $cover ) {
		$zip->addFromString( 'c.png', $cover );
	}
	$zip->close();
	$bytes = (string) file_get_contents( $path );
	unlink( $path );
	return $bytes;
};

const COVER_SOURCE = '11111111-1111-4111-8111-111111111111';
$db                = new Source_Store_Fake_WPDB();
$db->add_source();

/** Put a file in the folder and record it as a scan observed it. */
$objects = 0;
$file    = static function ( string $name, string $bytes ) use ( $root, $db, &$objects ): string {
	file_put_contents( "{$root}/books/{$name}", $bytes );
	clearstatcache();
	$stat = lstat( "{$root}/books/{$name}" );
	$db->add_object( ++$objects, "books/{$name}" );
	$db->exec( "UPDATE wp_free_library_source_objects SET size_bytes = {$stat['size']}, etag_fingerprint = '" . Free_Library_Local_Mount_Scan_Enumerator::stat_fingerprint( $stat ) . "' WHERE id = {$objects}" );
	return sprintf( '00000000-0000-4000-8000-%012d', $objects );
};

$registry                          = new Source_Fake_Registry();
$registry->sources[ COVER_SOURCE ] = array(
	'source'        => array(
		'source_id'                => COVER_SOURCE,
		'source_type'              => 'local_mount',
		'label'                    => 'Books',
		'enabled'                  => true,
		'configuration_generation' => 1,
	),
	'configuration' => array(
		'mount_alias' => 'library',
		'folder'      => 'books',
	),
	'revision'      => 1,
);
$mount                             = $root;
$touched                           = 0;
$service                           = new Free_Library_Source_Cover_Service(
	$db,
	'wp_',
	$registry,
	source_local_opener(
		static function () use ( &$mount, &$touched ): Free_Library_Source_Roots_Reader {
			++$touched;
			return new Free_Library_Source_Roots_Reader( array( 'library' => $mount ), array( 'abspath' => ABSPATH ) );
		}
	)
);
$row                               = static fn( ?array $cover ): array => array(
	'source_id' => COVER_SOURCE,
	'payload'   => array( 'cover' => $cover ),
);
$of                                = static fn( string $uuid ): array => $row( array( 'object_uuid' => $uuid ) );
$in                                = static fn( string $uuid ): array => $row( array( 'embedded_in' => $uuid ) );
$none                              = array( 'state' => 'none' );

// An image beside the book, in each of the four formats, named by its bytes only.
$png = $picture( 300, 450 );
foreach ( array(
	'png'  => 'image/png',
	'jpeg' => 'image/jpeg',
	'gif'  => 'image/gif',
	'webp' => 'image/webp',
) as $format => $mime ) {
	$bytes = $picture( 20, 30, $format );
	$read  = $service->read( $of( $file( "{$format}.dat", $bytes ) ) );
	cover_same(
		array(
			'state'  => 'ok',
			'bytes'  => $bytes,
			'mime'   => $mime,
			'width'  => 20,
			'height' => 30,
		),
		$read,
		"a {$format} file"
	);
}
$image = $file( 'cover.jpg', $png );
cover_same( 'image/png', $service->read( $of( $image ) )['mime'], 'the bytes name the format, not the file' );

// The cover inside an EPUB, and an EPUB without one; neither leaves a file behind.
$book = $file( 'with.epub', $epub( $png ) );
cover_same(
	array(
		'state'  => 'ok',
		'bytes'  => $png,
		'mime'   => 'image/png',
		'width'  => 300,
		'height' => 450,
	),
	$service->read( $in( $book ) ),
	'the cover of an EPUB'
);
foreach ( array( 'mobi', 'azw3' ) as $kindle ) {
	cover_same( $png, $service->read( $in( $file( "with.{$kindle}", kindle_book( array( 201 => pack( 'N', 0 ) ), array( $png ) ) ) ) )['bytes'], "the cover of a {$kindle}" );
	cover_same( $none, $service->read( $in( $file( "without.{$kindle}", kindle_book( array( 503 => 'Tale' ) ) ) ) ), "a {$kindle} without a cover" );
}
cover_same( $none, $service->read( $in( $file( 'fake.mobi', kindle_book( array( 201 => pack( 'N', 0 ) ), array( '<html>not an image</html>' ) ) ) ) ), 'a cover that is no image' );
cover_same( $none, $service->read( $in( $file( 'without.epub', $epub( null ) ) ) ), 'an EPUB without a cover' );
cover_same( $none, $service->read( $in( $file( 'broken.epub', 'PK not a book' ) ) ), 'a damaged EPUB' );
cover_same( array( "{$root}/tmp", array() ), array( sys_get_temp_dir(), glob( "{$root}/tmp/*" ) ), 'no temporary file is left' );

// What may not be shown.
cover_same( $none, $service->read( $row( null ) ), 'a work without a cover' );
cover_same( $none, $service->read( $of( '00000000-0000-4000-8000-999999999999' ) ), 'an unknown file' );
cover_same( $none, $service->read( $of( $file( 'fake.png', '<html>not an image</html>' ) ) ), 'a file that claims to be an image' );
cover_same( $none, $service->read( $of( $file( 'other.png', $picture( 20, 30, 'bmp' ) ) ) ), 'an image of another format' );
cover_same( $none, $service->read( $of( $file( 'header.png', "\x89PNG\r\n\x1a\nrest" ) ) ), 'a signature alone is not an image' );
$huge = static fn( int $width, int $height ): string => "\x89PNG\r\n\x1a\n" . pack( 'N', 13 ) . 'IHDR' . pack( 'NNC5', $width, $height, 8, 2, 0, 0, 0 ) . pack( 'N', 0 );
cover_same( 'ok', $service->read( $of( $file( 'forty.png', $huge( 8000, 5000 ) ) ) )['state'], 'forty megapixels' );
cover_same( $none, $service->read( $of( $file( 'more.png', $huge( 8001, 5000 ) ) ) ), 'too many pixels' );
$heavy   = $of( $file( 'heavy.png', str_pad( $png, Free_Library_Source_Cover_Service::MAX_BYTES + 1, "\0" ) ) );
$touched = 0;
cover_same( array( $none, 0 ), array( $service->read( $heavy ), $touched ), 'too many bytes, seen before the folder is touched' );

$changed = $file( 'changed.png', $png );
file_put_contents( "{$root}/books/changed.png", $png . 'more' );
cover_same( $none, $service->read( $of( $changed ) ), 'a changed file' );
$gone = $file( 'gone.png', $png );
unlink( "{$root}/books/gone.png" );
cover_same( $none, $service->read( $of( $gone ) ), 'a vanished file' );

$registry->sources[ COVER_SOURCE ]['source']['enabled'] = false;
cover_same( 'ok', $service->read( $of( $image ) )['state'], 'a paused source keeps its covers' );
$registry->sources[ COVER_SOURCE ]['source']['enabled']       = true;
$registry->sources[ COVER_SOURCE ]['configuration']['folder'] = 'other';
cover_same( $none, $service->read( $of( $image ) ), 'a file outside the source folder' );
$registry->sources[ COVER_SOURCE ]['configuration']['folder'] = 'books';
$second                       = '22222222-2222-4222-8222-222222222222';
$registry->sources[ $second ] = $registry->sources[ COVER_SOURCE ];
cover_same( $none, $service->read( array( 'source_id' => $second ) + $of( $image ) ), 'a file of another source' );

// Pages of a work: its PDF drawn by Poppler, else its cover as page 1.
$paged = static fn( string $uuid, string $format, ?array $cover ): array => array(
	'source_id' => COVER_SOURCE,
	'payload'   => array(
		'cover' => $cover,
		'files' => array(
			array(
				'object_uuid' => $uuid,
				'format'      => $format,
			),
		),
	),
);
$only  = $file( 'paged.epub', $epub( $png ) );
cover_same( array( 'image/png', 'none', 'none' ), array( $service->page( $paged( $only, 'epub', array( 'embedded_in' => $only ) ), 1 )['mime'], $service->page( $paged( $only, 'epub', array( 'embedded_in' => $only ) ), 2 )['state'], $service->page( $paged( $only, 'epub', null ), 9 )['state'] ), 'an EPUB has its cover as page 1' );
if ( is_executable( '/usr/bin/pdftoppm' ) ) {
	$pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 300]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
	require_once $includes . 'services/class-free-library-poppler-pdf-renderer.php';
	$drawn = $paged( $file( 'paged.pdf', $pdf ), 'pdf', null );
	$read  = $service->page( $drawn, 1 );
	cover_same( array( 'ok', 'image/jpeg', 800, 1200 ), array( $read['state'], $read['mime'] ?? null, $read['width'] ?? null, $read['height'] ?? null ), 'a page of a PDF, its longer side 1,200 pixels' );
	cover_same( 'none', $service->page( $drawn, 2 )['state'], 'a page it does not have' );
}

// A folder that does not answer.
$mount = $root . '/away';
cover_same( array( 'state' => 'unavailable' ), $service->read( $of( $image ) ), 'a root that is away' );
$mount = $root;
$registry->sources[ COVER_SOURCE ]['configuration']['folder'] = 'books/away';
$away = $file( 'away.png', $png );
$db->exec( "UPDATE wp_free_library_source_objects SET locator_ref = 'books/away/away.png' WHERE object_uuid = '{$away}'" );
cover_same( array( 'state' => 'unavailable' ), $service->read( $of( $away ) ), 'a folder that is away' );
$registry->sources[ COVER_SOURCE ]['configuration']['folder'] = 'books';

// The route.
$review     = new class() {
	public array $row;
	public function read( array $request ): array {
		return 'gone' === $this->row['source_id'] ? array(
			'state'       => 'failed',
			'reason_code' => 'not_found',
		) : array(
			'state' => 'ok',
			'rows'  => array( $this->row ),
		);
	}
};
$ready      = new Free_Library_Source_Service(
	array(
		'schema_verify' => static fn(): array => array( 'verified' => true ),
	)
);
$controller = new Free_Library_REST_Source_Proposals_Controller(
	array(
		'service'      => $ready,
		'review_store' => $review,
		'covers'       => $service,
	)
);
$controller->register_routes();
$uuid    = '123e4567-e89b-42d3-a456-000000000001';
$route   = "/free-library/v1/source-proposals/{$uuid}/cover";
$pattern = array_values( array_filter( array_keys( $GLOBALS['routes'] ), static fn( string $key ): bool => str_ends_with( $key, '/cover' ) ) )[0];
cover_same( 1, preg_match( '~^' . $pattern . '$~', $route ), 'the address of a cover' );
$definition = $GLOBALS['routes'][ $pattern ][0];

/** Dispatch and serve one request as WordPress does. */
$get = static function ( string $method = 'GET' ) use ( $controller, $definition, $route, $uuid ): array {
	$request = new WP_REST_Request( $route, array( 'uuid' => $uuid ), $method );
	$result  = $definition['permission_callback']( $request );
	if ( true === $result ) {
		$result = $definition['callback']( $request );
	}
	if ( $result instanceof WP_Error ) {
		$result = new WP_REST_Response( array( 'code' => $result->code ), $result->data['status'] );
	}
	$response = $GLOBALS['filters']['rest_post_dispatch']( $result, null, $request );
	$server   = new WP_REST_Server();
	ob_start();
	$served = $GLOBALS['filters']['rest_pre_serve_request']( false, $response, $request, $server );
	return array( $response, $served, (string) ob_get_clean(), $server );
};

// Refused before a file is touched.
$review->row        = $of( $image );
$GLOBALS['manager'] = false;
$touched            = 0;
list( $response )   = $get();
cover_same( array( 403, 0, 'private, no-store' ), array( $response->status, $touched, $response->headers['Cache-Control'] ), 'refused without touching the folder' );
$GLOBALS['manager'] = true;

// Without an image editor, a small original is sent and a large one is not.
list( $response, $served, $body, $server ) = $get();
cover_same( array( 200, true, $png ), array( $response->status, $served, $body ), 'the small original as it is' );
$headers = array(
	'Content-Type'           => 'image/png',
	'Content-Length'         => (string) strlen( $png ),
	'X-Content-Type-Options' => 'nosniff',
	'Cache-Control'          => 'private, max-age=86400',
);
cover_same( $headers, $response->headers, 'its headers, which the no-store filter leaves alone' );
cover_same( array( array( 'Cache-Control' => 'private, max-age=86400' ), array( 'Expires' ) ), array( $server->headers, $server->removed ), 'WordPress no-cache headers are replaced' );
list( , $served, $body ) = $get( 'HEAD' );
cover_same( array( true, '' ), array( $served, $body ), 'no body for HEAD' );

// A page of a book is kept nowhere.
$review->row = $paged( $only, 'epub', array( 'embedded_in' => $only ) );
$page_route = '/free-library/v1/source-proposals/' . $uuid . '/pages/1';
$page       = new WP_REST_Request( $page_route, array( 'uuid' => $uuid, 'page' => '1' ) );
$response   = $GLOBALS['filters']['rest_post_dispatch']( $controller->get_page( $page ), null, $page );
$server     = new WP_REST_Server();
ob_start();
$served = $GLOBALS['filters']['rest_pre_serve_request']( false, $response, $page, $server );
cover_same( array( 200, true, $png, 'private, no-store', 'private, no-store' ), array( $response->status, $served, ob_get_clean(), $response->headers['Cache-Control'], $server->headers['Cache-Control'] ), 'a page of a book stays in no cache' );

$review->row               = $of( $file( 'large.png', str_pad( $png, 204800, "\0" ) ) );
list( $response, $served ) = $get();
cover_same( array( 404, false, 'private, no-store' ), array( $response->status, $served, $response->headers['Cache-Control'] ), 'a large original needs an editor' );

$review->row = $row( null );
cover_same( 404, $get()[0]->status, 'no cover' );
$review->row = array( 'source_id' => 'gone' );
cover_same( 404, $get()[0]->status, 'no such work' );
$review->row = $of( $image );
$mount       = $root . '/away';
cover_same( 503, $get()[0]->status, 'the folder does not answer' );
$mount = $root;

// With an editor: 160 pixels wide, as WebP when it can write it, otherwise JPEG.
$GLOBALS['editor'] = new class() {
	public bool $webp    = true;
	public array $widths = array();
	public array $files  = array();
	public function resize( int $width, ?int $height ): bool {
		$this->widths[] = $width;
		return true;
	}
	public function supports_mime_type( string $mime ): bool {
		return $this->webp;
	}
	public function save( string $path, string $mime ): array {
		$this->files[] = $path;
		file_put_contents( $path, "small {$mime}" );
		return array(
			'path'      => $path,
			'mime-type' => $mime,
		);
	}
};
if ( $GLOBALS['editor'] ) {
	function wp_get_image_editor( string $path, array $args = array() ): object {
		$GLOBALS['editor']->files[] = $path;
		return $GLOBALS['editor'];
	}
}
list( $response, , $body ) = $get();
cover_same( array( 'small image/webp', 'image/webp', array( 160 ) ), array( $body, $response->headers['Content-Type'], $GLOBALS['editor']->widths ), 'a WebP thumbnail' );
$GLOBALS['editor']->webp   = false;
list( $response, , $body ) = $get();
cover_same( array( 'small image/jpeg', 'image/jpeg' ), array( $body, $response->headers['Content-Type'] ), 'JPEG where WebP cannot be written' );
$review->row               = $of( $file( 'tiny.png', $picture( 100, 150 ) ) );
$GLOBALS['editor']->widths = array();
$get();
cover_same( array(), $GLOBALS['editor']->widths, 'a small cover is not enlarged' );
cover_same( array(), array_filter( $GLOBALS['editor']->files, 'file_exists' ), 'the editor files are removed' );

fwrite( STDOUT, "PASS: covers of proposed works\n" );

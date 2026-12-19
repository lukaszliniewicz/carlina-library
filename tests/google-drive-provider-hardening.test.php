<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Descriptive contract fixture follows the repository test filename convention.
/**
 * Drive query literals use backslash escaping, permission listings page to
 * completion, and a range download never leaves more bytes on disk than the
 * requested range.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

/**
 * Minimal WordPress error value for this fixture.
 */
final class WP_Error {
	/**
	 * Error code.
	 *
	 * @var string
	 */
	private $code;
	/**
	 * Error message.
	 *
	 * @var string
	 */
	private $message;
	/**
	 * Error data.
	 *
	 * @var mixed
	 */
	private $data;

	/**
	 * Create one fixture error.
	 *
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 * @param mixed  $data    Error data.
	 */
	public function __construct( $code = '', $message = '', $data = null ) {
		$this->code    = (string) $code;
		$this->message = (string) $message;
		$this->data    = $data;
	}

	/**
	 * Return the fixture error code.
	 *
	 * @return string Error code.
	 */
	public function get_error_code() {
		return $this->code;
	}

	/**
	 * Return the fixture error message.
	 *
	 * @return string Error message.
	 */
	public function get_error_message() {
		return $this->message;
	}

	/**
	 * Return the fixture error data.
	 *
	 * @return mixed Error data.
	 */
	public function get_error_data() {
		return $this->data;
	}
}

/**
 * Identify fixture error values.
 *
 * @param mixed $value Candidate value.
 * @return bool Whether the value is a WP_Error.
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

/**
 * Return the fixture translated message unchanged.
 *
 * @param string      $text   Message.
 * @param string|null $domain Text domain.
 * @return string Message.
 */
function __( $text, $domain = null ) {
	unset( $domain );
	return (string) $text;
}

/**
 * Recorded range-download HTTP requests.
 *
 * @var list<array{url:string,args:array<string,mixed>}>
 */
$GLOBALS['drive_hardening_http'] = array();

/**
 * Record a range download and materialize the controlled streamed body.
 *
 * @param string              $url  Request URL.
 * @param array<string,mixed> $args Request arguments.
 * @return array<string,mixed> Synthetic HTTP response.
 */
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['drive_hardening_http'][] = array(
		'url'  => $url,
		'args' => $args,
	);
	$bytes = (int) ( $GLOBALS['drive_hardening_body_bytes'] ?? 0 );
	if ( isset( $args['filename'] ) && is_string( $args['filename'] ) ) {
		file_put_contents( $args['filename'], str_repeat( 'x', $bytes ) );
	}
	return $GLOBALS['drive_hardening_response'] ?? array(
		'response' => array( 'code' => 206 ),
		'headers'  => array(),
	);
}

/**
 * Return the synthetic HTTP status.
 *
 * @param array<string,mixed> $response Synthetic response.
 * @return int Status code.
 */
function wp_remote_retrieve_response_code( $response ) {
	return (int) ( $response['response']['code'] ?? 0 );
}

/**
 * Return one synthetic HTTP header.
 *
 * @param array<string,mixed> $response Synthetic response.
 * @param string              $header   Header name.
 * @return string Header value.
 */
function wp_remote_retrieve_header( $response, $header ) {
	return (string) ( $response['headers'][ $header ] ?? '' );
}

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-google-drive-api.php';

/**
 * Drive SDK double exposing a controlled files collection.
 */
final class Google_Service_Drive {
	/**
	 * Controlled files collection.
	 *
	 * @var mixed
	 */
	public $files;

	/**
	 * Bind the controlled files collection.
	 *
	 * @param mixed $client SDK client.
	 */
	public function __construct( $client ) {
		unset( $client );
		$this->files = $GLOBALS['drive_hardening_files'];
	}
}

/**
 * Record file listings and return queued pages.
 */
final class Drive_Hardening_Files {
	/**
	 * Listing parameters in call order.
	 *
	 * @var list<array<string,mixed>>
	 */
	public $list_calls = array();
	/**
	 * Queued listing results.
	 *
	 * @var list<Drive_Hardening_File_List>
	 */
	public $results = array();

	/**
	 * Record one listing and return the next queued result.
	 *
	 * @param array<string,mixed> $params Listing parameters.
	 * @return Drive_Hardening_File_List Queued result.
	 */
	public function listFiles( $params ) {
		$this->list_calls[] = $params;
		return array_shift( $this->results );
	}
}

/**
 * Minimal Drive file-list result.
 */
final class Drive_Hardening_File_List {
	/**
	 * Returned files.
	 *
	 * @var array<int,object>
	 */
	private $files;

	/**
	 * Store returned files.
	 *
	 * @param array<int,object> $files Files.
	 */
	public function __construct( array $files ) {
		$this->files = $files;
	}

	/**
	 * Return the files.
	 *
	 * @return array<int,object> Files.
	 */
	public function getFiles(): array {
		return $this->files;
	}
}

/**
 * One Drive permission value.
 */
final class Drive_Hardening_Permission {
	/**
	 * Permission ID.
	 *
	 * @var string
	 */
	private $id;
	/**
	 * Permission type.
	 *
	 * @var string
	 */
	private $type;

	/**
	 * Create one permission.
	 *
	 * @param string $id   Permission ID.
	 * @param string $type Permission type.
	 */
	public function __construct( $id, $type ) {
		$this->id   = (string) $id;
		$this->type = (string) $type;
	}

	/**
	 * Return the permission ID.
	 *
	 * @return string Permission ID.
	 */
	public function getId(): string {
		return $this->id;
	}

	/**
	 * Return the permission type.
	 *
	 * @return string Permission type.
	 */
	public function getType(): string {
		return $this->type;
	}
}

/**
 * One Drive permission-list page.
 */
final class Drive_Hardening_Permission_Page {
	/**
	 * Page permissions.
	 *
	 * @var array<int,Drive_Hardening_Permission>
	 */
	private $permissions;
	/**
	 * Next page token.
	 *
	 * @var string|null
	 */
	private $next;

	/**
	 * Create one page.
	 *
	 * @param array<int,Drive_Hardening_Permission> $permissions Page permissions.
	 * @param string|null                          $next        Next page token.
	 */
	public function __construct( array $permissions, $next ) {
		$this->permissions = $permissions;
		$this->next        = $next;
	}

	/**
	 * Return the page permissions.
	 *
	 * @return array<int,Drive_Hardening_Permission> Permissions.
	 */
	public function getPermissions(): array {
		return $this->permissions;
	}

	/**
	 * Return the next page token.
	 *
	 * @return string|null Next page token.
	 */
	public function getNextPageToken() {
		return $this->next;
	}
}

/**
 * Record permission listings and mutations.
 */
final class Drive_Hardening_Permissions {
	/**
	 * Listing arguments in call order.
	 *
	 * @var list<array<string,mixed>>
	 */
	public $list_calls = array();
	/**
	 * Queued permission pages.
	 *
	 * @var list<Drive_Hardening_Permission_Page>
	 */
	public $pages = array();
	/**
	 * Deleted permission IDs.
	 *
	 * @var list<string>
	 */
	public $deleted = array();

	/**
	 * Record one listing and return the next queued page.
	 *
	 * @param string              $file_id File ID.
	 * @param array<string,mixed> $args    Listing arguments.
	 * @return Drive_Hardening_Permission_Page Queued page.
	 */
	public function listPermissions( $file_id, $args ) {
		unset( $file_id );
		$this->list_calls[] = $args;
		return array_shift( $this->pages );
	}

	/**
	 * Record one permission deletion.
	 *
	 * @param string $file_id       File ID.
	 * @param string $permission_id Permission ID.
	 * @return void
	 */
	public function delete( $file_id, $permission_id ) {
		unset( $file_id );
		$this->deleted[] = (string) $permission_id;
	}
}

/**
 * Drive SDK service double exposing controlled permissions.
 */
final class Drive_Hardening_Service {
	/**
	 * Controlled permissions collection.
	 *
	 * @var Drive_Hardening_Permissions
	 */
	public $permissions;

	/**
	 * Bind the controlled permissions.
	 *
	 * @param Drive_Hardening_Permissions $permissions Permissions double.
	 */
	public function __construct( Drive_Hardening_Permissions $permissions ) {
		$this->permissions = $permissions;
	}
}

/**
 * Expose controlled client and service state without provider I/O.
 */
final class Drive_Hardening_API extends Free_Library_Google_Drive_API {
	/**
	 * Controlled SDK service.
	 *
	 * @var mixed
	 */
	public $service = null;
	/**
	 * Controlled SDK client.
	 *
	 * @var mixed
	 */
	public $client = null;

	/**
	 * Return a fixed opaque access token.
	 *
	 * @return string Access token.
	 */
	public function get_access_token() {
		return 'fixture-token';
	}

	/**
	 * Report authorization without option reads.
	 *
	 * @return bool Always authorized.
	 */
	public function is_authorized() {
		return true;
	}

	/**
	 * Return the controlled client.
	 *
	 * @return mixed Client.
	 */
	public function get_client() {
		return $this->client;
	}

	/**
	 * Return the controlled client or a non-null placeholder.
	 *
	 * @return mixed Client.
	 */
	protected function require_client() {
		return $this->client ?? (object) array( 'stub' => true );
	}

	/**
	 * Return the controlled service.
	 *
	 * @param mixed $client SDK client.
	 * @return mixed Service.
	 */
	protected function new_drive_service( $client ) {
		unset( $client );
		return $this->service;
	}

	/**
	 * Create a fixture without constructor work.
	 *
	 * @return self Fixture API.
	 */
	public static function fixture(): self {
		return ( new ReflectionClass( self::class ) )->newInstanceWithoutConstructor();
	}
}

$GLOBALS['drive_hardening_failures'] = array();

/**
 * Record one fixture expectation.
 *
 * @param bool   $condition Whether it held.
 * @param string $label     Failure label.
 * @return void
 */
function drive_hardening_check( bool $condition, string $label ): void {
	if ( ! $condition ) {
		$GLOBALS['drive_hardening_failures'][] = $label;
	}
}

$root      = sys_get_temp_dir() . '/free-library-drive-hardening-' . bin2hex( random_bytes( 8 ) );
mkdir( $root, 0700, true );
$target    = $root . '/range.bin';
$api       = Drive_Hardening_API::fixture();

// A range request carries an exact ceiling and keeps only the ranged bytes.
$GLOBALS['drive_hardening_response']   = array(
	'response' => array( 'code' => 206 ),
	'headers'  => array(
		'content-length' => '50',
		'content-range'  => 'bytes 0-49/50',
		'content-type'   => 'application/octet-stream',
	),
);
$GLOBALS['drive_hardening_body_bytes'] = 50;
$result                               = $api->download_file_range_to_path( 'file-1', $target, 0, 99 );
$last                                 = $GLOBALS['drive_hardening_http'][ count( $GLOBALS['drive_hardening_http'] ) - 1 ];
drive_hardening_check( is_array( $result ) && 206 === $result['status'], 'ranged download keeps the provider completion' );
drive_hardening_check( 100 === ( $last['args']['limit_response_size'] ?? null ), 'ranged download caps the streamed body at the exact range size' );
drive_hardening_check( 50 === filesize( $target ), 'ranged download writes the provider bytes' );

// Without a range the method keeps its full-download behavior.
@unlink( $target );
$result = $api->download_file_range_to_path( 'file-1', $target );
$last   = $GLOBALS['drive_hardening_http'][ count( $GLOBALS['drive_hardening_http'] ) - 1 ];
drive_hardening_check( is_array( $result ) && ! array_key_exists( 'limit_response_size', $last['args'] ), 'full download adds no range ceiling' );

// A provider that ignores Range leaves no file behind.
$GLOBALS['drive_hardening_response'] = array(
	'response' => array( 'code' => 200 ),
	'headers'  => array(),
);
$ignored = $api->download_file_range_to_path( 'file-1', $target, 0, 9 );
drive_hardening_check( is_wp_error( $ignored ) && 'gdrive_range_ignored' === $ignored->get_error_code() && ! file_exists( $target ), 'ignored range is refused and its file removed' );

// A provider that streams more than the range is refused and removed.
$GLOBALS['drive_hardening_response']   = array(
	'response' => array( 'code' => 206 ),
	'headers'  => array(),
);
$GLOBALS['drive_hardening_body_bytes'] = 11;
$exceeded                             = $api->download_file_range_to_path( 'file-1', $target, 0, 9 );
drive_hardening_check( is_wp_error( $exceeded ) && 'gdrive_range_exceeded' === $exceeded->get_error_code() && ! file_exists( $target ), 'over-long range body is refused and removed' );

// Drive query literals are backslash-escaped and identifiers validated.
$files                           = new Drive_Hardening_Files();
$files->results[]                = new Drive_Hardening_File_List( array() );
$GLOBALS['drive_hardening_files'] = $files;
$api->client                     = (object) array( 'stub' => true );
$found                           = $api->find_item_subfolder_by_id( 12, 'folder_1', "o'brien\\" );
drive_hardening_check( null === $found, 'absent subfolder stays absent' );
$query = (string) ( $files->list_calls[0]['q'] ?? '' );
drive_hardening_check( str_contains( $query, "name contains 'o\\'brien\\\\12_'" ), 'query literal escapes backslash before quote' );
drive_hardening_check( str_contains( $query, "and 'folder_1' in parents" ), 'valid parent identifier is interpolated unchanged' );
$invalid = $api->find_item_subfolder_by_id( 12, "folder'1" );
drive_hardening_check( is_wp_error( $invalid ) && 'gdrive_folder_invalid' === $invalid->get_error_code(), 'invalid parent identifier is refused before query construction' );

// Permission listing pages to completion before mutating visibility.
$permissions                       = new Drive_Hardening_Permissions();
$permissions->pages                = array(
	new Drive_Hardening_Permission_Page( array( new Drive_Hardening_Permission( 'p1', 'anyone' ) ), 'next-page' ),
	new Drive_Hardening_Permission_Page(
		array(
			new Drive_Hardening_Permission( 'p2', 'anyone' ),
			new Drive_Hardening_Permission( 'p3', 'user' ),
		),
		null
	),
);
$api->service                      = new Drive_Hardening_Service( $permissions );
$visibility                        = $api->set_file_visibility( 'file-1', 'private' );
drive_hardening_check( true === $visibility, 'private visibility completes' );
drive_hardening_check( array( 'p1', 'p2' ) === $permissions->deleted, 'public grants on every page are removed' );
drive_hardening_check( 2 === count( $permissions->list_calls ) && 100 === ( $permissions->list_calls[0]['pageSize'] ?? null ) && 'next-page' === ( $permissions->list_calls[1]['pageToken'] ?? null ), 'permission pages are followed with a bounded page size' );

@unlink( $target );
@rmdir( $root );

if ( array() !== $GLOBALS['drive_hardening_failures'] ) {
	foreach ( $GLOBALS['drive_hardening_failures'] as $failure ) {
		fwrite( STDERR, "FAIL: {$failure}\n" );
	}
	exit( 1 );
}
fwrite( STDOUT, "Google Drive query, permission and range hardening passed.\n" );

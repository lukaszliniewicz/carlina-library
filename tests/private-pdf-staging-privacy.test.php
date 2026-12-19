<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- The PHP contract runner requires this .test.php path.
/**
 * Private PDF staging protocol contract fixture.
 *
 * Provides WordPress and Google Drive SDK doubles for the actual API methods.
 *
 * @package FreeLibrary
 */

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile.MultipleFound -- Global shims and multiple provider doubles must share this isolated fixture.
// phpcs:disable Squiz.Commenting.ClassComment.Missing, Squiz.Commenting.VariableComment.Missing, Squiz.Commenting.FunctionComment.Missing -- Local fake SDK classes, properties, and helpers are test-only and are not product API.
// phpcs:disable WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Fake generated SDK methods preserve required camelCase accessors.

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-google-drive-api.php';

final class WP_Error {
	private $code;
	private $message;
	private $data;

	public function __construct( $code = '', $message = '', $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}

	public function get_error_data() {
		return $this->data;
	}
}

function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

function get_option( $key, $default = false ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.defaultFound -- Match the native WordPress function signature.
	$GLOBALS['private_pdf_state']['option_reads'][] = $key;
	return array_key_exists( $key, $GLOBALS['private_pdf_state']['options'] )
		? $GLOBALS['private_pdf_state']['options'][ $key ]
		: $default;
}

function wp_remote_request( $url, $args ) {
	$GLOBALS['private_pdf_state']['events'][]   = 'patch';
	$GLOBALS['private_pdf_state']['requests'][] = array(
		'url'  => $url,
		'args' => $args,
	);
	if ( $GLOBALS['private_pdf_state']['request_throws'] ) {
		throw new RuntimeException( 'synthetic provider credential detail' );
	}
	return $GLOBALS['private_pdf_state']['remote_response'];
}

function wp_remote_post( $url, $args ) {
	$GLOBALS['private_pdf_state']['events'][] = 'post';
	$GLOBALS['private_pdf_state']['posts'][]  = array(
		'url'  => $url,
		'args' => $args,
	);
	return $GLOBALS['private_pdf_state']['remote_response'];
}

function wp_remote_retrieve_response_code( $response ) {
	return is_array( $response ) ? ( $response['response']['code'] ?? 0 ) : 0;
}

function wp_remote_retrieve_header( $response, $header ) {
	return is_array( $response ) ? ( $response['headers'][ strtolower( $header ) ] ?? '' ) : '';
}

final class Google_Service_Drive_DriveFile {
	public $metadata;

	public function __construct( $metadata ) {
		$this->metadata = $metadata;
	}

	public function getId() {
		return $this->metadata['id'] ?? null;
	}
}

final class Private_PDF_Ids_Response {
	private $ids;

	public function __construct( $ids ) {
		$this->ids = $ids;
	}

	public function getIds() {
		return $this->ids;
	}
}

final class Private_PDF_Create_Response {
	private $id;

	public function __construct( $id ) {
		$this->id = $id;
	}

	public function getId() {
		return $this->id;
	}
}

final class Private_PDF_Permission {
	private $type;
	private $role;

	public function __construct( $type, $role ) {
		$this->type = $type;
		$this->role = $role;
	}

	public function getType() {
		return $this->type;
	}

	public function getRole() {
		return $this->role;
	}
}

final class Private_PDF_Missing_Role {
	public function getType() {
		return 'user';
	}
}

final class Private_PDF_Permission_Page {
	private $permissions;
	private $next_page_token;

	public function __construct( $permissions, $next_page_token = null ) {
		$this->permissions     = $permissions;
		$this->next_page_token = $next_page_token;
	}

	public function getPermissions() {
		return $this->permissions;
	}

	public function getNextPageToken() {
		return $this->next_page_token;
	}
}

final class Private_PDF_Missing_Page_Token {
	public function getPermissions() {
		return array( new Private_PDF_Permission( 'user', 'owner' ) );
	}
}

final class Private_PDF_Permission_Service {
	public $first_page;
	public $pages_by_token = array();
	public $throw_tokens   = array();
	public $calls          = array();

	public function listPermissions( $file_id, $args ) {
		$this->calls[]                            = array(
			'file_id' => $file_id,
			'args'    => $args,
		);
		$GLOBALS['private_pdf_state']['events'][] = 'permissions';
		$token                                    = $args['pageToken'] ?? null;
		if ( null === $token ) {
			return $this->first_page;
		}
		if ( isset( $this->throw_tokens[ $token ] ) ) {
			throw new RuntimeException( 'synthetic private permission response detail' );
		}
		if ( ! array_key_exists( $token, $this->pages_by_token ) ) {
			throw new RuntimeException( 'unexpected permission page token' );
		}
		return $this->pages_by_token[ $token ];
	}
}

final class Private_PDF_File_Service {
	public $generated_ids  = array( 'private-file-123' );
	public $created_id     = null;
	public $generate_error = false;
	public $create_error   = false;
	public $generate_calls = array();
	public $create_calls   = array();
	public $delete_calls   = array();

	public function generateIds( $args ) {
		$this->generate_calls[]                   = $args;
		$GLOBALS['private_pdf_state']['events'][] = 'generate';
		if ( $this->generate_error ) {
			throw new RuntimeException( 'synthetic generated-ID failure' );
		}
		return new Private_PDF_Ids_Response( $this->generated_ids );
	}

	public function create( $metadata, $args ) {
		$this->create_calls[]                     = array(
			'metadata' => $metadata->metadata,
			'args'     => $args,
		);
		$GLOBALS['private_pdf_state']['events'][] = 'create';
		if ( $this->create_error ) {
			throw new RuntimeException( 'synthetic placeholder creation failure' );
		}
		$id = null !== $this->created_id ? $this->created_id : $metadata->metadata['id'];
		return new Private_PDF_Create_Response( $id );
	}

	public function delete( $file_id ) {
		$this->delete_calls[] = $file_id;
	}
}

final class Private_PDF_Drive_Service {
	public $files;
	public $permissions;

	public function __construct() {
		$this->files       = new Private_PDF_File_Service();
		$this->permissions = new Private_PDF_Permission_Service();
	}
}

final class Google_Service_Drive {
	public $files;

	public function __construct( $client ) {
		$GLOBALS['private_pdf_state']['generic_clients'][] = $client;
		$this->files                                       = $GLOBALS['private_pdf_state']['generic_service']->files;
	}
}

final class Private_PDF_Test_API extends Free_Library_Google_Drive_API {
	public $authorized      = true;
	public $client          = null;
	public $token           = 'synthetic-server-token';
	public $drive           = null;
	public $clients         = array();
	public $service_clients = array();

	public function is_authorized() {
		return $this->authorized;
	}

	public function get_client() {
		$this->clients[] = true;
		return $this->client;
	}

	public function get_access_token() {
		return $this->token;
	}

	protected function new_drive_service( $client ) {
		$this->service_clients[] = $client;
		return $this->drive;
	}
}

function private_pdf_assert( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This is CLI assertion context, not rendered output.
	}
}

function private_pdf_error_status( $value, $status = 503 ) {
	return is_wp_error( $value ) && array( 'status' => $status ) === $value->get_error_data();
}

function private_pdf_owner_page( $next = null ) {
	return new Private_PDF_Permission_Page( array( new Private_PDF_Permission( 'user', 'owner' ) ), $next );
}

function private_pdf_api() {
	$GLOBALS['private_pdf_state']        = array(
		'events'          => array(),
		'option_reads'    => array(),
		'options'         => array( 'free_library_google_drive_folder_id' => 'configured-shared-root' ),
		'requests'        => array(),
		'posts'           => array(),
		'request_throws'  => false,
		'remote_response' => array(
			'response' => array( 'code' => 200 ),
			'headers'  => array( 'location' => 'https://upload.example/session/private-1' ),
		),
		'generic_clients' => array(),
		'generic_service' => new Private_PDF_Drive_Service(),
	);
	$api_reflection                      = new ReflectionClass( Private_PDF_Test_API::class );
	$api                                 = $api_reflection->newInstanceWithoutConstructor();
	$api->client                         = (object) array( 'client' => 'current-authorized-client' );
	$api->drive                          = new Private_PDF_Drive_Service();
	$api->drive->permissions->first_page = private_pdf_owner_page();
	return $api;
}

function private_pdf_set_pages( $permissions, array $page_specs ) {
	$permissions->first_page     = null;
	$permissions->pages_by_token = array();
	$request_token               = null;
	foreach ( $page_specs as $spec ) {
		$page = new Private_PDF_Permission_Page( $spec['permissions'], $spec['next'] ?? null );
		if ( null === $request_token ) {
			$permissions->first_page = $page;
		} else {
			$permissions->pages_by_token[ $request_token ] = $page;
		}
		$request_token = $spec['next'] ?? null;
	}
}

function private_pdf_upload_case( array $page_specs ) {
	$api = private_pdf_api();
	private_pdf_set_pages( $api->drive->permissions, $page_specs );
	$result = $api->get_private_pdf_resumable_upload_url( 42 );
	return array( $api, $result );
}

$checks = 0;

// Successful staging uses the actual API methods and proves permission order.
$api    = private_pdf_api();
$result = $api->get_private_pdf_resumable_upload_url( 321, 'https://library.example' );
++$checks;
private_pdf_assert(
	array(
		'upload_url' => 'https://upload.example/session/private-1',
		'file_id'    => 'private-file-123',
	) === $result,
	'An owner-only placeholder returns the exact resumable session and file ID.'
);
++$checks;
private_pdf_assert(
	array( 'count' => 1 ) === $api->drive->files->generate_calls[0]
		&& 1 === count( $api->drive->files->create_calls ),
	'Exactly one file ID is generated and one placeholder is created.'
);
$create_call = $api->drive->files->create_calls[0];
++$checks;
private_pdf_assert(
	array(
		'id'       => 'private-file-123',
		'name'     => 'free-library-private-upload-private-file-123.pdf',
		'mimeType' => 'application/pdf',
	) === $create_call['metadata']
		&& ! array_key_exists( 'parents', $create_call['metadata'] )
		&& array(
			'fields'                  => 'id',
			'ignoreDefaultVisibility' => true,
		) === $create_call['args'],
	'The placeholder has an opaque name, no parent, and ignores inherited default visibility.'
);
++$checks;
private_pdf_assert(
	array( 'generate', 'create', 'permissions', 'patch' ) === $GLOBALS['private_pdf_state']['events'],
	'All permission pages are checked after creation and before the upload session is requested.'
);
$permission_call = $api->drive->permissions->calls[0];
++$checks;
private_pdf_assert(
	'private-file-123' === $permission_call['file_id']
		&& array(
			'fields'   => 'nextPageToken,permissions(id,type,role)',
			'pageSize' => 100,
		) === $permission_call['args'],
	'The verifier requests complete role-bearing permission records with a bounded page size.'
);
$request = $GLOBALS['private_pdf_state']['requests'][0];
++$checks;
private_pdf_assert(
	'https://www.googleapis.com/upload/drive/v3/files/private-file-123?uploadType=resumable' === $request['url']
		&& 'PATCH' === $request['args']['method']
		&& '{}' === $request['args']['body']
		&& 15 === $request['args']['timeout']
		&& 0 === $request['args']['redirection'],
	'The resumable request patches the exact placeholder with a metadata-only body and bounded transport settings.'
);
++$checks;
private_pdf_assert(
	array(
		'Authorization'           => 'Bearer synthetic-server-token',
		'Content-Type'            => 'application/json; charset=UTF-8',
		'X-Upload-Content-Type'   => 'application/pdf',
		'X-Upload-Content-Length' => '321',
		'Origin'                  => 'https://library.example',
	) === $request['args']['headers'],
	'The resumable request carries the server token, PDF type, exact size, and trusted origin.'
);
++$checks;
private_pdf_assert(
	array() === $GLOBALS['private_pdf_state']['option_reads']
		&& array() === $api->drive->files->delete_calls,
	'Private staging ignores the configured shared root and retains its placeholder without option or deletion side effects.'
);

// The public verifier always performs a fresh complete read.
$api = private_pdf_api();
++$checks;
private_pdf_assert( true === $api->assert_private_pdf_upload_is_owner_only( 'private-file-123' ), 'One fresh user-owner grant is accepted.' );
$api->drive->permissions->first_page = new Private_PDF_Permission_Page(
	array( new Private_PDF_Permission( 'user', 'reader' ) )
);
++$checks;
private_pdf_assert(
	private_pdf_error_status( $api->assert_private_pdf_upload_is_owner_only( 'private-file-123' ) )
		&& 2 === count( $api->drive->permissions->calls ),
	'A changed ACL is reread and denied instead of relying on cached ownership authority.'
);

$denial_cases = array(
	'empty permission set'      => array(
		array(
			'permissions' => array(),
			'next'        => null,
		),
	),
	'owner absent'              => array(
		array(
			'permissions' => array( new Private_PDF_Permission( 'user', 'reader' ) ),
			'next'        => null,
		),
	),
	'multiple owners'           => array(
		array(
			'permissions' => array( new Private_PDF_Permission( 'user', 'owner' ), new Private_PDF_Permission( 'user', 'owner' ) ),
			'next'        => null,
		),
	),
	'anyone grant'              => array(
		array(
			'permissions' => array( new Private_PDF_Permission( 'user', 'owner' ), new Private_PDF_Permission( 'anyone', 'reader' ) ),
			'next'        => null,
		),
	),
	'domain grant'              => array(
		array(
			'permissions' => array( new Private_PDF_Permission( 'domain', 'reader' ) ),
			'next'        => null,
		),
	),
	'empty continuation token'  => array(
		array(
			'permissions' => array( new Private_PDF_Permission( 'user', 'owner' ) ),
			'next'        => '',
		),
	),
	'other user grant'          => array(
		array(
			'permissions' => array( new Private_PDF_Permission( 'user', 'writer' ) ),
			'next'        => null,
		),
	),
	'group grant'               => array(
		array(
			'permissions' => array( new Private_PDF_Permission( 'group', 'reader' ) ),
			'next'        => null,
		),
	),
	'missing role'              => array(
		array(
			'permissions' => array( new Private_PDF_Missing_Role() ),
			'next'        => null,
		),
	),
	'malformed permission list' => array(
		array(
			'permissions' => array( 'unexpected' => new Private_PDF_Permission( 'user', 'owner' ) ),
			'next'        => null,
		),
	),
);
foreach ( $denial_cases as $label => $page_specs ) {
	list( $api, $denied ) = private_pdf_upload_case( $page_specs );
	++$checks;
	private_pdf_assert( private_pdf_error_status( $denied ), $label . ' must fail closed with a fixed 503 error.' );
	++$checks;
	private_pdf_assert(
		1 === count( $api->drive->files->create_calls )
			&& empty( $GLOBALS['private_pdf_state']['requests'] )
			&& empty( $api->drive->files->delete_calls ),
		$label . ' must block PATCH and retain the empty placeholder.'
	);
}

// Every valid page is examined, including later broad grants and pagination faults.
list( $api, $denied ) = private_pdf_upload_case(
	array(
		array(
			'permissions' => array( new Private_PDF_Permission( 'user', 'owner' ) ),
			'next'        => 'later',
		),
		array(
			'permissions' => array( new Private_PDF_Permission( 'anyone', 'reader' ) ),
			'next'        => null,
		),
	)
);
++$checks;
private_pdf_assert(
	private_pdf_error_status( $denied ) && 2 === count( $api->drive->permissions->calls ) && empty( $GLOBALS['private_pdf_state']['requests'] ),
	'A broad grant on a later page is found before any upload session is requested.'
);

$api                                 = private_pdf_api();
$api->drive->permissions->first_page = private_pdf_owner_page( 'unreadable-page' );
$api->drive->permissions->throw_tokens['unreadable-page'] = true;
++$checks;
private_pdf_assert(
	private_pdf_error_status( $api->assert_private_pdf_upload_is_owner_only( 'private-file-123' ) )
		&& 2 === count( $api->drive->permissions->calls ),
	'An unreadable continuation page makes the owner-only proof unavailable.'
);

$api                                 = private_pdf_api();
$api->drive->permissions->first_page = new Private_PDF_Missing_Page_Token();
++$checks;
private_pdf_assert(
	private_pdf_error_status( $api->assert_private_pdf_upload_is_owner_only( 'private-file-123' ) )
		&& 1 === count( $api->drive->permissions->calls ),
	'A malformed permission page without a continuation accessor is unavailable.'
);

$api = private_pdf_api();
++$checks;
private_pdf_assert(
	private_pdf_error_status( $api->assert_private_pdf_upload_is_owner_only( 'invalid file id' ) )
		&& empty( $api->drive->permissions->calls ),
	'An invalid file identity is rejected before the permission service is queried.'
);

$api = private_pdf_api();
private_pdf_set_pages(
	$api->drive->permissions,
	array(
		array(
			'permissions' => array( new Private_PDF_Permission( 'user', 'owner' ) ),
			'next'        => 'repeat',
		),
		array(
			'permissions' => array( new Private_PDF_Permission( 'user', 'owner' ) ),
			'next'        => 'repeat',
		),
	)
);
++$checks;
private_pdf_assert(
	private_pdf_error_status( $api->assert_private_pdf_upload_is_owner_only( 'private-file-123' ) )
		&& 2 === count( $api->drive->permissions->calls ),
	'A repeated page token is rejected without issuing another read.'
);

$many_pages = array();
for ( $page_number = 0; $page_number < 10; $page_number++ ) {
	$many_pages[] = array(
		'permissions' => array( new Private_PDF_Permission( 'user', 'owner' ) ),
		'next'        => 'token-' . ( $page_number + 1 ),
	);
}
$api = private_pdf_api();
private_pdf_set_pages( $api->drive->permissions, $many_pages );
++$checks;
private_pdf_assert(
	private_pdf_error_status( $api->assert_private_pdf_upload_is_owner_only( 'private-file-123' ) )
		&& 10 === count( $api->drive->permissions->calls ),
	'More than ten permission pages are rejected at the fixed page bound.'
);

// Invalid identity, authorization, token, generation, and creation all stop before PATCH.
$api                              = private_pdf_api();
$api->drive->files->generated_ids = array( 'invalid file id' );
++$checks;
private_pdf_assert(
	private_pdf_error_status( $api->get_private_pdf_resumable_upload_url( 2 ) )
		&& empty( $api->drive->files->create_calls )
		&& empty( $api->drive->permissions->calls ),
	'A malformed generated ID cannot be created, verified, or uploaded.'
);

$api                           = private_pdf_api();
$api->drive->files->created_id = 'different-id';
++$checks;
private_pdf_assert(
	private_pdf_error_status( $api->get_private_pdf_resumable_upload_url( 2 ) )
		&& empty( $api->drive->permissions->calls )
		&& empty( $GLOBALS['private_pdf_state']['requests'] ),
	'A mismatched created identity blocks both ACL proof and resumable session creation.'
);

$api             = private_pdf_api();
$api->authorized = false;
++$checks;
private_pdf_assert(
	private_pdf_error_status( $api->get_private_pdf_resumable_upload_url( 2 ) )
		&& empty( $api->drive->files->generate_calls ),
	'Missing Drive authorization stops before ID generation.'
);

$api        = private_pdf_api();
$api->token = null;
++$checks;
private_pdf_assert(
	private_pdf_error_status( $api->get_private_pdf_resumable_upload_url( 2 ) )
		&& empty( $api->drive->files->generate_calls ),
	'Missing access token stops before ID generation.'
);

$api = private_pdf_api();
++$checks;
private_pdf_assert(
	private_pdf_error_status( $api->get_private_pdf_resumable_upload_url( 0 ), 400 )
		&& empty( $api->drive->files->generate_calls ),
	'Nonpositive byte counts are rejected before provider access.'
);

$api = private_pdf_api();
++$checks;
private_pdf_assert(
	private_pdf_error_status( $api->get_private_pdf_resumable_upload_url( 2, "https://library.example\r\nInjected: yes" ), 400 )
		&& empty( $api->drive->files->generate_calls ),
	'An invalid Origin header is rejected before provider access.'
);

$api                               = private_pdf_api();
$api->drive->files->generate_error = true;
++$checks;
private_pdf_assert(
	private_pdf_error_status( $api->get_private_pdf_resumable_upload_url( 2 ) )
		&& empty( $api->drive->files->create_calls ),
	'A generated-ID provider failure returns a fixed error.'
);

$api                             = private_pdf_api();
$api->drive->files->create_error = true;
++$checks;
private_pdf_assert(
	private_pdf_error_status( $api->get_private_pdf_resumable_upload_url( 2 ) )
		&& empty( $api->drive->permissions->calls )
		&& empty( $GLOBALS['private_pdf_state']['requests'] ),
	'A placeholder creation failure prevents ACL reads and upload session creation.'
);

// Resumable-session provider failures never leak its error body or delete the placeholder.
$remote_failures = array(
	new WP_Error( 'provider_secret', 'provider response contained a private credential' ),
	array(
		'response' => array( 'code' => 502 ),
		'body'     => 'provider response contained a private credential',
	),
	array(
		'response' => array( 'code' => 200 ),
		'headers'  => array(),
	),
);
foreach ( $remote_failures as $remote_response ) {
	$api = private_pdf_api();
	$GLOBALS['private_pdf_state']['remote_response'] = $remote_response;
	$failure = $api->get_private_pdf_resumable_upload_url( 2 );
	++$checks;
	private_pdf_assert( private_pdf_error_status( $failure ), 'A resumable-session failure returns a fixed 503 error.' );
	++$checks;
	private_pdf_assert(
		false === strpos( $failure->get_error_message(), 'credential' )
			&& empty( $api->drive->files->delete_calls ),
		'Provider details are hidden and the empty placeholder is retained after session failure.'
	);
}

$api = private_pdf_api();
$GLOBALS['private_pdf_state']['request_throws'] = true;
$failure                                        = $api->get_private_pdf_resumable_upload_url( 2 );
++$checks;
private_pdf_assert(
	private_pdf_error_status( $failure )
		&& false === strpos( $failure->get_error_message(), 'credential' ),
	'A thrown HTTP transport error is converted to a fixed message.'
);

// The existing generic API continues to use the configured shared folder and POST body.
$api = private_pdf_api();
$GLOBALS['private_pdf_state']['generic_service']->files->generated_ids = array( 'generic-generated-id' );
$generic = $api->get_resumable_upload_url( 'legacy-original.pdf', 'application/pdf', 45, 'https://library.example' );
++$checks;
private_pdf_assert(
	array(
		'upload_url' => 'https://upload.example/session/private-1',
		'file_id'    => 'generic-generated-id',
	) === $generic
		&& empty( $GLOBALS['private_pdf_state']['requests'] )
		&& 1 === count( $GLOBALS['private_pdf_state']['posts'] ),
	'The unchanged generic method still creates its POST resumable session.'
);
$generic_body = json_decode( $GLOBALS['private_pdf_state']['posts'][0]['args']['body'], true );
++$checks;
private_pdf_assert(
	'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable' === $GLOBALS['private_pdf_state']['posts'][0]['url']
		&& 'legacy-original.pdf' === ( $generic_body['name'] ?? null )
		&& array( 'configured-shared-root' ) === ( $generic_body['parents'] ?? null ),
	'The existing generic workflow retains its caller name and configured shared-folder parent.'
);

fwrite( STDOUT, 'Private PDF staging privacy: ' . $checks . " checks passed.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- The standalone PHP test reports its result to STDOUT.

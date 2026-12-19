<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- The PHP contract runner requires a descriptive .test.php filename.
/**
 * Contract fixture for Google Drive folder client availability.
 *
 * Provides minimal WordPress and Drive SDK doubles for create_folder().
 *
 * @package FreeLibrary
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- This standalone contract fixture keeps its isolated provider doubles together.

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

/**
 * Minimal WordPress error double for the standalone contract fixture.
 *
 * @package FreeLibrary
 */
final class WP_Error {
	/**
	 * Holds the synthetic error code.
	 *
	 * @var string
	 */
	private $code;

	/**
	 * Holds the synthetic error message.
	 *
	 * @var string
	 */
	private $message;

	/**
	 * Stores the synthetic error fields.
	 *
	 * @param string $code Error code.
	 * @param string $message Error message.
	 */
	public function __construct( $code, $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}

	/**
	 * Returns the synthetic WordPress error code.
	 *
	 * @return string Error code.
	 */
	public function get_error_code() {
		return $this->code;
	}

	/**
	 * Returns the synthetic WordPress error message.
	 *
	 * @return string Error message.
	 */
	public function get_error_message() {
		return $this->message;
	}
}

/**
 * Identify the synthetic WordPress error value.
 *
 * @param mixed $value Candidate value.
 * @return bool Whether the value is a WP_Error.
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-google-drive-api.php';

/**
 * Models a Drive file returned by the folder-list operation.
 */
final class Google_Drive_Folder_Availability_File {
	/**
	 * Holds the synthetic Drive file ID.
	 *
	 * @var string
	 */
	private $id;

	/**
	 * Stores a synthetic Drive file ID.
	 *
	 * @param string $id Synthetic Drive file ID.
	 */
	public function __construct( $id ) {
		$this->id = $id;
	}

	/**
	 * Returns the synthetic Drive file ID.
	 *
	 * @return string Synthetic Drive file ID.
	 */
	public function getId() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Match the generated Google Drive SDK method name.
		return $this->id;
	}
}

/**
 * Models a Drive file-list response.
 */
final class Google_Drive_Folder_Availability_List {
	/**
	 * Holds the synthetic files in the response.
	 *
	 * @var array<int,Google_Drive_Folder_Availability_File>
	 */
	private $files;

	/**
	 * Stores synthetic Drive files for a list response.
	 *
	 * @param array<int,Google_Drive_Folder_Availability_File> $files Synthetic files.
	 */
	public function __construct( $files ) {
		$this->files = $files;
	}

	/**
	 * Returns the synthetic files in the response.
	 *
	 * @return array<int,Google_Drive_Folder_Availability_File> Synthetic files.
	 */
	public function getFiles() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Match the generated Google Drive SDK method name.
		return $this->files;
	}
}

/**
 * Models the Drive file-creation response.
 */
final class Google_Drive_Folder_Availability_Created_File {
	/**
	 * Holds the synthetic created Drive file ID.
	 *
	 * @var string
	 */
	private $id;

	/**
	 * Stores a synthetic created Drive file ID.
	 *
	 * @param string $id Synthetic created Drive file ID.
	 */
	public function __construct( $id ) {
		$this->id = $id;
	}

	/**
	 * Returns the synthetic created Drive file ID.
	 *
	 * @return string Synthetic created Drive file ID.
	 */
	public function getId() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Match the generated Google Drive SDK method name.
		return $this->id;
	}
}

/**
 * Models the SDK DriveFile metadata object.
 */
final class Google_Service_Drive_DriveFile {
	/**
	 * Holds the submitted file metadata.
	 *
	 * @var array<string,mixed>
	 */
	public $metadata;

	/**
	 * Stores metadata passed to the SDK constructor.
	 *
	 * @param array<string,mixed> $metadata Submitted file metadata.
	 */
	public function __construct( $metadata ) {
		$this->metadata = $metadata;
	}
}

/**
 * Records Drive folder lookup and creation calls.
 */
final class Google_Drive_Folder_Availability_Files {
	/**
	 * Holds files returned by the folder lookup.
	 *
	 * @var array<int,Google_Drive_Folder_Availability_File>
	 */
	public $existing_files = array();

	/**
	 * Records the arguments supplied to listFiles().
	 *
	 * @var array<int,array<string,string>>
	 */
	public $list_calls = array();

	/**
	 * Records metadata and options supplied to create().
	 *
	 * @var array<int,array{metadata:Google_Service_Drive_DriveFile,options:array<string,string>}>
	 */
	public $create_calls = array();

	/**
	 * Supplies an optional synthetic provider exception.
	 *
	 * @var Exception|null
	 */
	public $create_exception = null;

	/**
	 * Records and returns a folder lookup response.
	 *
	 * @param array<string,string> $options Drive lookup arguments.
	 * @return Google_Drive_Folder_Availability_List Synthetic list response.
	 */
	public function listFiles( $options ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Match the generated Google Drive SDK method name.
		$this->list_calls[] = $options;
		return new Google_Drive_Folder_Availability_List( $this->existing_files );
	}

	/**
	 * Records and returns a synthetic created folder.
	 *
	 * @param Google_Service_Drive_DriveFile $metadata Folder metadata.
	 * @param array<string,string>           $options Drive create arguments.
	 * @return Google_Drive_Folder_Availability_Created_File Synthetic created folder.
	 * @throws Exception When the synthetic provider failure is selected.
	 */
	public function create( $metadata, $options ) {
		$this->create_calls[] = array(
			'metadata' => $metadata,
			'options'  => $options,
		);
		if ( $this->create_exception ) {
			throw $this->create_exception;
		}
		return new Google_Drive_Folder_Availability_Created_File( 'created-folder-1' );
	}
}

/**
 * Models the SDK Drive service and rejects a missing client.
 */
final class Google_Service_Drive {
	/**
	 * Counts SDK service construction attempts.
	 *
	 * @var int
	 */
	public static $construction_count = 0;

	/**
	 * Supplies the fake Drive files resource to each service instance.
	 *
	 * @var Google_Drive_Folder_Availability_Files|null
	 */
	public static $files_resource = null;

	/**
	 * Exposes the synthetic Drive files resource.
	 *
	 * @var Google_Drive_Folder_Availability_Files
	 */
	public $files;

	/**
	 * Requires a client and exposes the synthetic files resource.
	 *
	 * @param mixed $client Current Drive SDK client.
	 * @throws TypeError When the Drive SDK client is absent.
	 */
	public function __construct( $client ) {
		++self::$construction_count;
		if ( ! $client ) {
			throw new TypeError( 'Google Drive service requires a client.' );
		}
		$this->files = self::$files_resource;
	}
}

/**
 * Exposes controlled authorization and client availability to the fixture.
 */
final class Google_Drive_Folder_Availability_API extends Free_Library_Google_Drive_API {
	/**
	 * Controls the synthetic authorization result.
	 *
	 * @var bool
	 */
	public $authorized = true;

	/**
	 * Supplies the synthetic SDK client.
	 *
	 * @var mixed
	 */
	public $client = null;

	/**
	 * Counts client retrieval calls.
	 *
	 * @var int
	 */
	public $client_calls = 0;

	/**
	 * Returns the configured synthetic authorization result.
	 *
	 * @return bool Authorization result.
	 */
	public function is_authorized() {
		return $this->authorized;
	}

	/**
	 * Counts and returns the configured synthetic SDK client.
	 *
	 * @return mixed Synthetic SDK client.
	 */
	public function get_client() {
		++$this->client_calls;
		return $this->client;
	}

	/**
	 * Asserts one folder-client availability contract condition.
	 *
	 * @param bool   $condition Whether the condition holds.
	 * @param string $message Failure description.
	 * @return void
	 * @throws RuntimeException When the condition does not hold.
	 */
	public static function assert_condition( $condition, $message ) {
		if ( ! $condition ) {
			throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The standalone CLI runner reports this assertion failure.
		}
	}

	/**
	 * Creates a test API without invoking the production singleton constructor.
	 *
	 * @return Google_Drive_Folder_Availability_API Fixture API.
	 */
	public static function create_test_instance() {
		$reflection = new ReflectionClass( self::class );
		return $reflection->newInstanceWithoutConstructor();
	}

	/**
	 * Resets provider doubles for one test case.
	 *
	 * @param Google_Drive_Folder_Availability_Files $files Provider fake.
	 * @return void
	 */
	public static function reset_provider( $files ) {
		Google_Service_Drive::$construction_count = 0;
		Google_Service_Drive::$files_resource     = $files;
	}
}

// Unauthorized requests stop before client, SDK, or provider access.
$unauthorized_api             = Google_Drive_Folder_Availability_API::create_test_instance();
$unauthorized_api->authorized = false;
$unauthorized_files           = new Google_Drive_Folder_Availability_Files();
Google_Drive_Folder_Availability_API::reset_provider( $unauthorized_files );
$unauthorized_result = $unauthorized_api->create_folder( 'Course Files', 'parent-123' );
Google_Drive_Folder_Availability_API::assert_condition( $unauthorized_result instanceof WP_Error, 'Unauthorized folder creation must return a WordPress error.' );
Google_Drive_Folder_Availability_API::assert_condition( 'not_authorized' === $unauthorized_result->get_error_code(), 'Unauthorized folder creation must keep its established error code.' );
Google_Drive_Folder_Availability_API::assert_condition( 0 === $unauthorized_api->client_calls, 'Unauthorized folder creation must not request a client.' );
Google_Drive_Folder_Availability_API::assert_condition( 0 === Google_Service_Drive::$construction_count, 'Unauthorized folder creation must not construct the Drive SDK service.' );
Google_Drive_Folder_Availability_API::assert_condition( array() === $unauthorized_files->list_calls && array() === $unauthorized_files->create_calls, 'Unauthorized folder creation must not call the provider.' );

// An absent client yields the same finite error as the existing folder lookup.
foreach ( array( null, false ) as $missing_client ) {
	$missing_api         = Google_Drive_Folder_Availability_API::create_test_instance();
	$missing_api->client = $missing_client;
	$missing_files       = new Google_Drive_Folder_Availability_Files();
	Google_Drive_Folder_Availability_API::reset_provider( $missing_files );
	$missing_result = $missing_api->create_folder( 'Course Files', 'parent-123' );
	Google_Drive_Folder_Availability_API::assert_condition( $missing_result instanceof WP_Error, 'A missing client must return a WordPress error.' );
	Google_Drive_Folder_Availability_API::assert_condition( 'client_init_error' === $missing_result->get_error_code(), 'A missing client must return client_init_error.' );
	Google_Drive_Folder_Availability_API::assert_condition( 'Google Drive client failed to initialize' === $missing_result->get_error_message(), 'A missing client must reuse the established initialization message.' );
	Google_Drive_Folder_Availability_API::assert_condition( 1 === $missing_api->client_calls, 'A missing-client request must retrieve the client exactly once.' );
	Google_Drive_Folder_Availability_API::assert_condition( 0 === Google_Service_Drive::$construction_count, 'A missing client must be rejected before SDK construction.' );
	Google_Drive_Folder_Availability_API::assert_condition( array() === $missing_files->list_calls && array() === $missing_files->create_calls, 'A missing client must not call the provider.' );
}

// Existing folders retain their identifier and perform only the lookup.
$existing_api                   = Google_Drive_Folder_Availability_API::create_test_instance();
$existing_api->client           = (object) array( 'fixture' => true );
$existing_files                 = new Google_Drive_Folder_Availability_Files();
$existing_files->existing_files = array( new Google_Drive_Folder_Availability_File( 'existing-folder-1' ) );
Google_Drive_Folder_Availability_API::reset_provider( $existing_files );
$existing_result = $existing_api->create_folder( 'Course Files', 'parent-123' );
Google_Drive_Folder_Availability_API::assert_condition( 'existing-folder-1' === $existing_result, 'An existing folder must return its existing ID.' );
Google_Drive_Folder_Availability_API::assert_condition( 1 === $existing_api->client_calls, 'An existing-folder request must retrieve the client once.' );
Google_Drive_Folder_Availability_API::assert_condition( 1 === Google_Service_Drive::$construction_count, 'An existing-folder request must construct one Drive SDK service.' );
Google_Drive_Folder_Availability_API::assert_condition( 1 === count( $existing_files->list_calls ), 'An existing-folder request must perform one lookup.' );
Google_Drive_Folder_Availability_API::assert_condition( array() === $existing_files->create_calls, 'An existing-folder request must not create a folder.' );
Google_Drive_Folder_Availability_API::assert_condition(
	array(
		'q'      => "mimeType='application/vnd.google-apps.folder' and trashed=false and name='Course Files' and 'parent-123' in parents",
		'fields' => 'files(id)',
		'spaces' => 'drive',
	) === $existing_files->list_calls[0],
	'Folder lookup must preserve its query and SDK options.'
);

// Missing folders preserve the exact metadata, parent and fields argument.
$create_api         = Google_Drive_Folder_Availability_API::create_test_instance();
$create_api->client = (object) array( 'fixture' => true );
$create_files       = new Google_Drive_Folder_Availability_Files();
Google_Drive_Folder_Availability_API::reset_provider( $create_files );
$create_result = $create_api->create_folder( 'Course Files', 'parent-123' );
Google_Drive_Folder_Availability_API::assert_condition( 'created-folder-1' === $create_result, 'A new folder must return its created ID.' );
Google_Drive_Folder_Availability_API::assert_condition( 1 === $create_api->client_calls, 'A folder-create request must retrieve the client once.' );
Google_Drive_Folder_Availability_API::assert_condition( 1 === Google_Service_Drive::$construction_count, 'A folder-create request must construct one Drive SDK service.' );
Google_Drive_Folder_Availability_API::assert_condition( 1 === count( $create_files->list_calls ), 'A folder-create request must first perform one lookup.' );
Google_Drive_Folder_Availability_API::assert_condition( 1 === count( $create_files->create_calls ), 'An absent folder must be created exactly once.' );
Google_Drive_Folder_Availability_API::assert_condition(
	array(
		'name'     => 'Course Files',
		'mimeType' => 'application/vnd.google-apps.folder',
		'parents'  => array( 'parent-123' ),
	) === $create_files->create_calls[0]['metadata']->metadata,
	'Folder creation must preserve its exact name, MIME type and parent.'
);
Google_Drive_Folder_Availability_API::assert_condition( array( 'fields' => 'id' ) === $create_files->create_calls[0]['options'], 'Folder creation must preserve the requested response fields.' );

// Provider Exceptions keep the established create_folder_failed mapping.
$exception_api                     = Google_Drive_Folder_Availability_API::create_test_instance();
$exception_api->client             = (object) array( 'fixture' => true );
$exception_files                   = new Google_Drive_Folder_Availability_Files();
$exception_files->create_exception = new Exception( 'synthetic provider failure' );
Google_Drive_Folder_Availability_API::reset_provider( $exception_files );
$exception_result = $exception_api->create_folder( 'Course Files', 'parent-123' );
Google_Drive_Folder_Availability_API::assert_condition( $exception_result instanceof WP_Error, 'A provider Exception must return a WordPress error.' );
Google_Drive_Folder_Availability_API::assert_condition( 'create_folder_failed' === $exception_result->get_error_code(), 'A provider Exception must keep the create_folder_failed code.' );
Google_Drive_Folder_Availability_API::assert_condition( 'synthetic provider failure' === $exception_result->get_error_message(), 'A provider Exception must keep its existing message mapping.' );
Google_Drive_Folder_Availability_API::assert_condition( 1 === $exception_api->client_calls, 'A provider Exception request must retrieve the client once.' );
Google_Drive_Folder_Availability_API::assert_condition( 1 === Google_Service_Drive::$construction_count, 'A provider Exception request must construct one Drive SDK service.' );
Google_Drive_Folder_Availability_API::assert_condition( 1 === count( $exception_files->list_calls ) && 1 === count( $exception_files->create_calls ), 'A provider Exception during creation must follow one lookup and one create call.' );

// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound

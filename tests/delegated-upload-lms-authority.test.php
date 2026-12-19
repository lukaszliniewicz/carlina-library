<?php
/**
 * Native delegated-upload authority keeps the staged claim immutable.
 *
 * @package FreeLibrary\Tests
 */

// phpcs:disable WordPress.Files.FileName, Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile.MultipleFound -- One standalone process supplies the fixed native boundary doubles.
declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
/** Fixed error value for the isolated authority process. */
final class WP_Error {
	/**
	 * Create the local error value.
	 *
	 * @param string $code Error code.
	 * @param string $message Safe message.
	 * @param array  $data Error data.
	 */
	public function __construct( public string $code, public string $message, public array $data ) {}
}
/**
 * Identify the local error value.
 *
 * @param mixed $value Candidate result.
 * @return bool
 */
function is_wp_error( $value ): bool {
	return $value instanceof WP_Error; }
/**
 * Keep the ambient principal anonymous.
 *
 * @return int
 */
function get_current_user_id(): int {
	return 0; }
/**
 * This fixture supplies no editorial override.
 *
 * @param int $actor Candidate principal.
 * @return bool
 */
function free_library_is_editor_or_admin( int $actor ): bool {
	return in_array( $actor, array(), true ); }
/** Account eligibility is independent from course authority. */
final class Free_Library_MCP_Connect_Adapter {
	/**
	 * Current account eligibility.
	 *
	 * @var bool
	 */
	public static bool $eligible = true;
	/**
	 * Check the fixed actor and its current eligibility.
	 *
	 * @param int $actor Verified principal.
	 * @return bool
	 */
	public static function account_eligible( int $actor ): bool {
		return self::$eligible && 44 === $actor; }
}
/** Fixed table-name service for the isolated database. */
final class Free_Library_Database {
	/**
	 * Create the fixed table service.
	 *
	 * @return self
	 */
	public static function instance(): self {
		return new self(); }
	/**
	 * Resolve only the table used by this authority boundary.
	 *
	 * @param string $name Logical table.
	 * @return string
	 * @throws RuntimeException When an unexpected table is requested.
	 */
	public function get_table_name( string $name ): string {
		if ( 'item_versions' !== $name ) {
			throw new RuntimeException( 'Unexpected fixture table.' );
		}
		return 'fixture_versions'; }
}
/** Uncached current-stage database double. */
final class Authority_Database {
	/**
	 * Current simulated database failure.
	 *
	 * @var string
	 */
	public string $last_error = '';
	/**
	 * Current staged version.
	 *
	 * @var object|null
	 */
	public ?object $row = null;
	/**
	 * Validate the fixed statement's bound identity.
	 *
	 * @param string $sql Statement template.
	 * @param string $table Bound table.
	 * @param int    $id Bound stage ID.
	 * @return string
	 * @throws RuntimeException When a bound fixture identity is invalid.
	 */
	public function prepare( string $sql, string $table, int $id ): string {
		if ( 'fixture_versions' !== $table || $id < 1 ) {
			throw new RuntimeException( 'Unexpected fixture statement.' );
		}
		return $sql; }
	/**
	 * Return the current synthetic stage.
	 *
	 * @param string $sql Prepared read.
	 * @return object|null
	 * @throws RuntimeException When an unexpected statement is used.
	 */
	public function get_row( string $sql ): ?object {
		if ( ! str_contains( $sql, 'SELECT' ) ) {
			throw new RuntimeException( 'Unexpected fixture read.' );
		}
		return $this->row; }
}
/** Separate strict mutation and continuation decisions. */
final class Free_Library_REST_Uploads_Controller {
	/**
	 * Recorded authority calls.
	 *
	 * @var array
	 */
	public static array $calls = array();
	/**
	 * Current native course revision.
	 *
	 * @var int
	 */
	public static int $current_revision = 9;
	/**
	 * Current native permission result.
	 *
	 * @var bool
	 */
	public static bool $allowed = true;
	/**
	 * Simulate a failed native dependency.
	 *
	 * @var bool
	 */
	public static bool $throws = false;
	/**
	 * Simulate a mismatched returned identity.
	 *
	 * @var bool
	 */
	public static bool $wrong_echo = false;
	/**
	 * Frozen original native context.
	 *
	 * @var array
	 */
	public static array $context = array();
	/**
	 * Require the current revision for a new mutation.
	 *
	 * @param array $input Native fields.
	 * @param int   $actor Verified principal.
	 * @return array|WP_Error
	 */
	public function preflight_delegated_upload( array $input, int $actor ): array|WP_Error {
		self::$calls[] = array( 'preflight', $input, $actor, get_current_user_id() );
		return ( $input['expected_revision'] ?? 0 ) === self::$current_revision
			? self::$context : new WP_Error( 'course_revision_conflict', 'Stale mutation.', array( 'status' => 409 ) );
	}
	/**
	 * Reprove current authority while retaining the frozen claim.
	 *
	 * @param array $input Original native fields.
	 * @param int   $actor Verified principal.
	 * @return array|WP_Error
	 * @throws RuntimeException When the configured native dependency fails.
	 */
	public function revalidate_delegated_upload( array $input, int $actor ): array|WP_Error {
		self::$calls[] = array( 'continuation', $input, $actor, get_current_user_id() );
		if ( self::$throws ) {
			throw new RuntimeException( 'Private native failure.' );
		}
		if ( ! self::$allowed ) {
			return new WP_Error( 'forbidden_lms_upload', 'Native permission denied.', array( 'status' => 403 ) );
		}
		return self::$wrong_echo ? array_replace( self::$context, array( 'expected_revision' => self::$current_revision ) ) : self::$context;
	}
}
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-delegated-upload-authority.php';
$assertions                                    = 0;
$assert                                        = static function ( bool $ok, string $message ) use ( &$assertions ): void {
	if ( ! $ok ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Isolated CLI assertion, never browser output.
		throw new RuntimeException( $message );
	}
	++$assertions;
};
$context                                       = array(
	'course_id'         => 77,
	'entity_type'       => 'attachment',
	'entity_id'         => 88,
	'role'              => 'main',
	'language_code'     => 'en',
	'timeline_group'    => 'original',
	'expected_revision' => 9,
	'source_version_id' => 0,
);
Free_Library_REST_Uploads_Controller::$context = $context;
$input  = array(
	'lms_course_id'     => 77,
	'lms_entity_type'   => 'attachment',
	'lms_entity_id'     => 88,
	'version_role'      => 'main',
	'language_code'     => 'en',
	'timeline_group'    => 'original',
	'expected_revision' => 9,
);
$target = Free_Library_Delegated_Upload_Authority::target( 'drive', false, $input, 44 );
$assert( is_array( $target ) && $target['lms'] === $context, 'Issuance uses the strict native preflight and its exact normalized context.' );
$row = (object) array(
	'id'                => 101,
	'item_id'           => 0,
	'author_id'         => 44,
	'readiness_status'  => 'pending',
	'source_type'       => 'google_drive',
	'source_value'      => 'synthetic-drive-id',
	'version_role'      => 'main',
	'language_code'     => 'en',
	'timeline_group'    => 'original',
	'source_version_id' => 0,
	// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Fixed synthetic metadata outside WordPress bootstrap.
	'source_metadata'   => json_encode( array( 'lms_upload_claim' => array_merge( $context, array( 'claimed_by_user_id' => 44 ) ) ) ),
);
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The actual authority reads this isolated database double.
$wpdb      = new Authority_Database();
$wpdb->row = clone $row;
$state     = array(
	'actor'    => 44,
	'provider' => 'drive',
	'target'   => $target,
	'identity' => array(
		'stage_id'    => 101,
		'provider_id' => 'synthetic-drive-id',
	),
);
Free_Library_REST_Uploads_Controller::$current_revision = 12;
$stale_issuance = Free_Library_Delegated_Upload_Authority::target( 'drive', false, $input, 44 );
$assert( $stale_issuance instanceof WP_Error && 409 === $stale_issuance->data['status'], 'A new mutation still cannot use a stale expected revision.' );
$assert( true === Free_Library_Delegated_Upload_Authority::check( $state ), 'An already-staged upload survives legitimate course revision advance.' );
$last_call = end( Free_Library_REST_Uploads_Controller::$calls );
$assert(
	'continuation' === $last_call[0] && 44 === $last_call[2] && 0 === $last_call[3]
	&& 9 === $last_call[1]['expected_revision'],
	'Continuing bytes use the verified explicit actor with ambient user zero and retain the frozen revision.'
);
foreach ( array( 'course_id', 'entity_type', 'entity_id', 'role', 'language_code', 'timeline_group', 'expected_revision', 'source_version_id' ) as $field ) {
	$changed                            = $state;
	$changed['target']['lms'][ $field ] = is_int( $context[ $field ] ) ? $context[ $field ] + 1 : $context[ $field ] . '-other';
	$calls                              = count( Free_Library_REST_Uploads_Controller::$calls );
	$assert(
		Free_Library_Delegated_Upload_Authority::check( $changed ) instanceof WP_Error
		&& count( Free_Library_REST_Uploads_Controller::$calls ) === $calls,
		'A modified frozen claim fails before native continuation.'
	);
}
foreach ( array(
	'author_id'         => 45,
	'readiness_status'  => 'ready',
	'source_value'      => 'other-provider-id',
	'source_version_id' => 2,
) as $field => $value ) {
	$wpdb->row         = clone $row;
	$wpdb->row->$field = $value;
	$assert( Free_Library_Delegated_Upload_Authority::check( $state ) instanceof WP_Error, 'Current staged identity drift denies continuation.' );
}
$wpdb->row                                     = clone $row;
Free_Library_REST_Uploads_Controller::$allowed = false;
$assert( Free_Library_Delegated_Upload_Authority::check( $state ) instanceof WP_Error, 'Loss of current native course permission denies continuation.' );
Free_Library_REST_Uploads_Controller::$allowed    = true;
Free_Library_REST_Uploads_Controller::$wrong_echo = true;
$assert( Free_Library_Delegated_Upload_Authority::check( $state ) instanceof WP_Error, 'A gateway cannot rebind the frozen ticket to its newer revision.' );
Free_Library_REST_Uploads_Controller::$wrong_echo = false;
Free_Library_REST_Uploads_Controller::$throws     = true;
$unavailable                                      = Free_Library_Delegated_Upload_Authority::check( $state );
$assert( $unavailable instanceof WP_Error && 503 === $unavailable->data['status'], 'Native continuation failure cannot use a permissive fallback.' );
Free_Library_REST_Uploads_Controller::$throws = false;
Free_Library_MCP_Connect_Adapter::$eligible   = false;
$assert( Free_Library_Delegated_Upload_Authority::check( $state ) instanceof WP_Error, 'Account eligibility remains required for continuing bytes.' );
Free_Library_MCP_Connect_Adapter::$eligible = true;
$wpdb->row                                  = null;
$assert( Free_Library_Delegated_Upload_Authority::check( $state ) instanceof WP_Error, 'A removed stage denies continuation.' );
$wpdb->row        = clone $row;
$wpdb->last_error = 'Synthetic unavailable database.';
$unavailable      = Free_Library_Delegated_Upload_Authority::check( $state );
$assert( $unavailable instanceof WP_Error && 503 === $unavailable->data['status'], 'A failed current stage read cannot reuse stale authority.' );
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain CLI measurement contains only an integer count.
echo "PASS LMS delegated-upload authority ({$assertions} assertions)\n";

<?php

define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['fl_download_user_id'] = 0;
$GLOBALS['fl_download_user_reads'] = 0;
$GLOBALS['fl_legacy_helper_calls'] = 0;
$GLOBALS['fl_approved_members'] = array();
$GLOBALS['fl_editor'] = false;
$GLOBALS['fl_download_options'] = array();
$GLOBALS['fl_policy_db_error_after_membership'] = false;
function get_current_user_id() {
	++$GLOBALS['fl_download_user_reads'];
	return $GLOBALS['fl_download_user_id']; }
function get_option( $name, $fallback = false ) {
	return array_key_exists( $name, $GLOBALS['fl_download_options'] ) ? $GLOBALS['fl_download_options'][ $name ] : $fallback; }
function current_user_can( $capability ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- The isolated actor is not granted WordPress capabilities by this fixture.
	return false; }
function free_library_is_editor_or_admin() {
	return ! empty( $GLOBALS['fl_editor'] );
}
function free_library_current_user_has_member_access(): bool {
	if ( ! empty( $GLOBALS['fl_policy_db_error_after_membership'] ) ) {
		$GLOBALS['wpdb']->last_error = 'synthetic canonical policy SQL error';
	}
	return in_array( (int) $GLOBALS['fl_download_user_id'], $GLOBALS['fl_approved_members'], true );
}
/**
 * Exercise or supply one isolated contract-fixture operation.
 *
 * @param mixed $item Synthetic fixture input.
 * @return mixed
 * @throws RuntimeException When a synthetic contract fault is selected.
 */
function free_library_user_can_edit_item( $item ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- The synthetic host signature deliberately accepts arguments whose values this fault double does not consume.
	++$GLOBALS['fl_legacy_helper_calls'];
	return true; }
/**
 * Exercise or supply one isolated contract-fixture operation.
 *
 * @param mixed $item Synthetic fixture input.
 * @param mixed $operation Synthetic fixture input.
 * @param mixed $share_token Synthetic fixture input.
 * @return mixed
 * @throws RuntimeException When a synthetic contract fault is selected.
 */
function free_library_can_user_access_item( $item, $operation, $share_token = '' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- The synthetic host signature deliberately accepts arguments whose values this fault double does not consume.
	++$GLOBALS['fl_legacy_helper_calls'];
	return true; }
class Free_Library_Database {
    public static function instance() { return new self(); }
    public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}
// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- This standalone fixture supplies several cooperating host doubles in one isolated process.
/** Synthetic optional-host contract double for an isolated CLI fixture. */
class FL_Download_Authoring_Base {
// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
	/**
	 * Synthetic state controlled by the CLI fixture.
	 *
	 * @var mixed
	 */
	public static $result = array();
	/**
	 * Synthetic state controlled by the CLI fixture.
	 *
	 * @var mixed
	 */
	public static $calls = array();
	/**
	 * Synthetic state controlled by the CLI fixture.
	 *
	 * @var mixed
	 */
	public static $preview_result = array();
	/**
	 * Synthetic state controlled by the CLI fixture.
	 *
	 * @var mixed
	 */
	public static $preview_calls = array();
	/**
	 * Synthetic state controlled by the CLI fixture.
	 *
	 * @var mixed
	 */
	public static $throw = false;
	/**
	 * Exercise or supply one isolated contract-fixture operation.
	 *
	 * @param mixed $course Synthetic fixture input.
	 * @param mixed $version Synthetic fixture input.
	 * @param mixed $user Synthetic fixture input.
	 * @return mixed
	 * @throws RuntimeException When the synthetic read fault is selected.
	 */
	public static function authorize_working_media_read( $course, $version, $user = null ) {
		self::$calls[] = array( $course, $version, $user );
		if ( self::$throw ) {
			throw new RuntimeException( 'synthetic normal failure' );
		}
		return self::$result;
	}
}
if ( '--no-preview' === ( $argv[1] ?? '' ) ) {
	// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- This standalone fixture supplies several cooperating host doubles in one isolated process.
	/** Synthetic optional-host contract double for an isolated CLI fixture. */
	class Free_Library_LMS_Authoring_Adapter extends FL_Download_Authoring_Base {}
	// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
} else {
	// phpcs:disable Generic.Classes.DuplicateClassName.Found, Generic.Files.OneObjectStructurePerFile.MultipleFound -- Host variants run in separate PHP processes; these classes are never loaded together.
	/** Synthetic optional-host contract double for an isolated CLI fixture. */
	class Free_Library_LMS_Authoring_Adapter extends FL_Download_Authoring_Base {
	// phpcs:enable Generic.Classes.DuplicateClassName.Found, Generic.Files.OneObjectStructurePerFile.MultipleFound
		/**
		 * Exercise or supply one isolated contract-fixture operation.
		 *
		 * @param mixed $course Synthetic fixture input.
		 * @param mixed $version Synthetic fixture input.
		 * @param mixed $user Synthetic fixture input.
		 * @return mixed
		 * @throws RuntimeException When a synthetic contract fault is selected.
		 */
		public static function authorize_working_preview_media_read( $course, $version, $user = null ) {
			self::$preview_calls[] = array( $course, $version, $user );
			if ( self::$throw ) {
				throw new RuntimeException( 'synthetic preview failure' );
			}
			return self::$preview_result;
		}
	}
}
// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- This standalone fixture supplies several cooperating host doubles in one isolated process.
/** Synthetic optional-host contract double for an isolated CLI fixture. */
class Free_Library_LMS_Adapter {
// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
	/**
	 * Synthetic state controlled by the CLI fixture.
	 *
	 * @var mixed
	 */
	public static $result = array();
	/**
	 * Synthetic state controlled by the CLI fixture.
	 *
	 * @var mixed
	 */
	public static $calls = array();
	/**
	 * Synthetic state controlled by the CLI fixture.
	 *
	 * @var mixed
	 */
	public static $throw = false;
	/**
	 * Exercise or supply one isolated contract-fixture operation.
	 *
	 * @param mixed $course Synthetic fixture input.
	 * @param mixed $version Synthetic fixture input.
	 * @param mixed $user Synthetic fixture input.
	 * @return mixed
	 * @throws RuntimeException When the synthetic read fault is selected.
	 */
	public static function authorize_published_media_read( $course, $version, $user = null ) {
		self::$calls[] = array( $course, $version, $user );
		if ( self::$throw ) {
			throw new RuntimeException( 'synthetic publication failure' );
		}
		return self::$result;
	}
}
class FL_LMS_Download_Request implements ArrayAccess {
    private $route;
    private $params;
	/**
	 * Exercise or supply one isolated contract-fixture operation.
	 *
	 * @param mixed $version Synthetic fixture input.
	 * @param mixed $course Synthetic fixture input.
	 * @param mixed $view Synthetic fixture input.
	 * @return mixed
	 * @throws RuntimeException When a synthetic contract fault is selected.
	 */
	public function __construct( $version, $course = 7, $view = null ) {
		$this->route  = array(
			'type' => 'version',
			'id'   => $version,
		);
		$this->params = array(
			'lms_course_id' => $course,
			'view'          => $view,
		);
	}
	/**
	 * Exercise or supply one isolated contract-fixture operation.
	 *
	 * @param mixed $name Synthetic fixture input.
	 * @return mixed
	 * @throws RuntimeException When a synthetic contract fault is selected.
	 */
	public function get_param( $name ) {
		return $this->params[ $name ] ?? null;
	}
	/**
	 * Exercise or supply one isolated contract-fixture operation.
	 *
	 * @param mixed $offset Synthetic fixture input.
	 * @return mixed
	 */
    #[\ReturnTypeWillChange]
	public function offsetExists( $offset ) {
		return isset( $this->route[ $offset ] );
	}
	/**
	 * Exercise or supply one isolated contract-fixture operation.
	 *
	 * @param mixed $offset Synthetic fixture input.
	 * @return mixed
	 */
    #[\ReturnTypeWillChange]
	public function offsetGet( $offset ) {
		return $this->route[ $offset ] ?? null;
	}
	/**
	 * Exercise or supply one isolated contract-fixture operation.
	 *
	 * @param mixed $offset Synthetic fixture input.
	 * @param mixed $value Synthetic fixture input.
	 * @return mixed
	 */
    #[\ReturnTypeWillChange]
	public function offsetSet( $offset, $value ) {
		$this->route[ $offset ] = $value;
	}
	/**
	 * Exercise or supply one isolated contract-fixture operation.
	 *
	 * @param mixed $offset Synthetic fixture input.
	 * @return mixed
	 */
    #[\ReturnTypeWillChange]
	public function offsetUnset( $offset ) {
		unset( $this->route[ $offset ] );
	}
}
class FL_LMS_Download_WPDB {
    public $prefix = 'wp_';
	/**
	 * Synthetic state controlled by the CLI fixture.
	 *
	 * @var mixed
	 */
	public $versions   = array(
		501 => 'ready',
		502 => 'processing',
	);
    public $last_error = '';
	/**
	 * Synthetic state controlled by the CLI fixture.
	 *
	 * @var mixed
	 */
	public $fault   = '';
    public $queries = array();
	public $items = array();
	public $version_items = array(
		501 => 0,
		502 => 0,
	);
	/**
	 * Exercise or supply one isolated contract-fixture operation.
	 *
	 * @param mixed $query Synthetic fixture input.
	 * @param mixed ...$args Synthetic fixture input.
	 * @return mixed
	 * @throws RuntimeException When a synthetic contract fault is selected.
	 */
	public function prepare( $query, ...$args ) {
		$index = 0;
		return preg_replace_callback(
			'/%[ids]/',
			function ( $match ) use ( $args, &$index ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.matchFound -- The local regular-expression callback keeps its existing match argument.
				$value = $args[ $index++ ];
				if ( '%i' === $match[0] ) {
					return '`' . $value . '`';
				}
				return '%d' === $match[0] ? (string) (int) $value : "'" . addslashes( $value ) . "'";
			},
			$query
		);
	}
	/**
	 * Exercise or supply one isolated contract-fixture operation.
	 *
	 * @param mixed $query Synthetic fixture input.
	 * @return mixed
	 * @throws RuntimeException When a synthetic contract fault is selected.
	 */
	public function get_row( $query ) {
		$this->queries[] = $query;
		if ( 'throw' === $this->fault ) {
			throw new RuntimeException( 'synthetic Library read failure' );
		}
		$this->last_error = 'diagnostic' === $this->fault ? 'synthetic Library error despite ready row' : '';
		if ( preg_match( '/FROM `?wp_free_library_items`? WHERE id = (\d+)/', $query, $match ) ) {
			if ( 'item-diagnostic' === $this->fault ) {
				$this->last_error = 'synthetic item SQL error';
				return null;
			}
			$item = $this->items[ (int) $match[1] ] ?? null;
			return is_array( $item ) ? (object) $item : null;
		}
		if ( ! preg_match( '/FROM `?wp_free_library_item_versions`? WHERE id = (\d+)/', $query, $match ) ) {
			return null;
		}
		$id = (int) $match[1];
		if ( ! isset( $this->versions[ $id ] ) ) {
			return null;
		}
		return (object) array(
			'id'               => 'wrong-id' === $this->fault ? 999 : $id,
			'item_id'          => $this->version_items[ $id ] ?? 0,
			'readiness_status' => $this->versions[ $id ],
		);
	}
	public function get_var( $query ) {
		unset( $query );
		return null;
	}
	public function get_col( $query ) {
		unset( $query );
		return array();
	}
}
function fl_download_assert( $condition, $message ) {
	if ( $condition ) {
		return;
	}
	fwrite( STDERR, "FAIL: {$message}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- The standalone CLI assertion writes its failure to STDERR without a WordPress filesystem runtime.
	exit( 1 );
}
/**
 * Exercise or supply one isolated contract-fixture operation.
 *
 * @param mixed $decision Synthetic fixture input.
 * @param mixed $reason Synthetic fixture input.
 * @param mixed $version Synthetic fixture input.
 * @return mixed
 * @throws RuntimeException When a synthetic contract fault is selected.
 */
function fl_version_result( $decision = 'allow', $reason = 'manager_allowed', $version = 501 ) {
	return array(
		'decision'           => $decision,
		'reason'             => $reason,
		'course_id'          => 7,
		'library_version_id' => $version,
		'contract_version'   => 1,
		'source'             => 'gateway',
	);
}
/**
 * Exercise or supply one isolated contract-fixture operation.
 *
 * @param mixed $principal Synthetic fixture input.
 * @return mixed
 * @throws RuntimeException When a synthetic contract fault is selected.
 */
function fl_reset_download( $principal = 90 ) {
	$GLOBALS['fl_download_user_id']                     = $principal;
	$GLOBALS['fl_download_user_reads']                  = 0;
	$GLOBALS['fl_legacy_helper_calls']                  = 0;
	$GLOBALS['fl_approved_members']                     = array();
	$GLOBALS['fl_editor']                               = false;
	$GLOBALS['fl_download_options']                     = array();
	$GLOBALS['fl_policy_db_error_after_membership']      = false;
	Free_Library_LMS_Authoring_Adapter::$calls          = array();
	Free_Library_LMS_Authoring_Adapter::$preview_calls  = array();
	Free_Library_LMS_Authoring_Adapter::$throw          = false;
	Free_Library_LMS_Authoring_Adapter::$result         = fl_version_result();
	Free_Library_LMS_Authoring_Adapter::$preview_result = fl_version_result( 'allow', 'preview_allowed' );
	Free_Library_LMS_Adapter::$calls                    = array();
	Free_Library_LMS_Adapter::$throw                    = false;
	Free_Library_LMS_Adapter::$result                   = fl_version_result( 'deny', 'published_source_not_found' );
	$GLOBALS['wpdb']                                    = new FL_LMS_Download_WPDB(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Only the standalone fixture process uses this synthetic state; no live WordPress runtime is loaded.
}
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php';
$controller = ( new ReflectionClass( 'Free_Library_REST_Uploads_Controller' ) )->newInstanceWithoutConstructor();
/**
 * Exercise or supply one isolated contract-fixture operation.
 *
 * @param mixed $expected Synthetic fixture input.
 * @param mixed $message Synthetic fixture input.
 * @param mixed $version Synthetic fixture input.
 * @param mixed $view Synthetic fixture input.
 * @return mixed
 * @throws RuntimeException When a synthetic contract fault is selected.
 */
function fl_check_download( $expected, $message, $version = 501, $view = null, $expected_user_reads = 1 ) {
	global $controller;
	fl_download_assert( $expected === $controller->check_download_permissions( new FL_LMS_Download_Request( $version, 7, $view ) ), $message );
	fl_download_assert( $expected_user_reads === $GLOBALS['fl_download_user_reads'], 'LMS permission uses the current principal through its required authority paths' );
	fl_download_assert( 0 === $GLOBALS['fl_legacy_helper_calls'], 'LMS request never invokes the legacy helper stand-ins counted by this fixture' );
}
if ( '--no-preview' === ( $argv[1] ?? '' ) ) {
	fl_reset_download();
	Free_Library_LMS_Adapter::$result = fl_version_result( 'allow', 'published_content_allowed' );
	fl_check_download( false, 'missing optional preview capability fails closed', 501, 'working_draft' );
	fl_download_assert( array() === Free_Library_LMS_Adapter::$calls && array() === Free_Library_LMS_Authoring_Adapter::$calls, 'missing preview capability has no normal or published fallback' );
	echo "PASS: missing preview\n";
	exit;
}
foreach ( array(
	90 => 'manager_allowed',
	55 => 'translator_assigned',
) as $principal => $reason ) {
	fl_reset_download( $principal );
	Free_Library_LMS_Authoring_Adapter::$result = fl_version_result( 'allow', $reason );
	fl_check_download( true, 'normal working authority plus exact ready Library row' );
	fl_download_assert( array( array( 7, 501, $principal ) ) === Free_Library_LMS_Authoring_Adapter::$calls, 'exact normal principal' );
}
foreach ( array( null, '' ) as $view ) {
	fl_reset_download( 0 );
	Free_Library_LMS_Authoring_Adapter::$result = fl_version_result( 'deny', 'invalid_request' );
	Free_Library_LMS_Adapter::$result           = fl_version_result( 'allow', 'published_content_allowed' );
	fl_check_download( true, 'anonymous exact immutable adapter authority', 501, $view );
	fl_download_assert( array( array( 7, 501, 0 ) ) === Free_Library_LMS_Adapter::$calls && array() === Free_Library_LMS_Authoring_Adapter::$preview_calls, 'default view uses exact anonymous published capability' );
}
foreach ( array( fl_version_result( 'deny', 'working_source_unready' ), fl_version_result( 'unavailable', 'authorization_failed' ), array(), array( 'decision' => 'malformed' ) ) as $working ) {
	fl_reset_download( 0 );
	Free_Library_LMS_Authoring_Adapter::$result = $working;
	Free_Library_LMS_Adapter::$result           = fl_version_result( 'allow', 'published_content_allowed' );
	fl_check_download( true, 'normal failure may use only immutable published adapter authority' );
}
foreach ( array(
	'course_id'          => 999,
	'library_version_id' => 599,
	'contract_version'   => 2,
	'source'             => 'none',
) as $field => $bad ) {
	foreach ( array( 'normal', 'published', 'preview' ) as $family ) {
		fl_reset_download();
		$value                                      = fl_version_result();
		$value[ $field ]                            = $bad;
		Free_Library_LMS_Authoring_Adapter::$result = 'normal' === $family ? $value : array();
		Free_Library_LMS_Adapter::$result           = 'published' === $family ? $value : array();
		Free_Library_LMS_Authoring_Adapter::$preview_result = $value;
		fl_check_download( false, "{$family}: wrong echoed identity/source fails closed", 501, 'preview' === $family ? 'working_draft' : null );
	}
}
foreach ( array( 'normal', 'published', 'preview' ) as $family ) {
	foreach ( array( 'processing', 'missing', 'diagnostic', 'throw', 'wrong-id' ) as $fault ) {
		fl_reset_download();
		Free_Library_LMS_Authoring_Adapter::$result = 'normal' === $family ? fl_version_result() : array();
		Free_Library_LMS_Adapter::$result           = 'published' === $family ? fl_version_result( 'allow', 'published_content_allowed' ) : array();
		if ( 'processing' === $fault ) {
			$GLOBALS['wpdb']->versions[501] = 'processing';
		} elseif ( 'missing' === $fault ) {
			unset( $GLOBALS['wpdb']->versions[501] );
		} else {
			$GLOBALS['wpdb']->fault = $fault;
		}
		fl_check_download( false, "{$family}: independently checked Library {$fault} fails closed", 501, 'preview' === $family ? 'working_draft' : null );
	}
}
fl_reset_download( 56 );
Free_Library_LMS_Authoring_Adapter::$result = fl_version_result( 'deny', 'translator_not_assigned' );
fl_check_download( false, 'denied working request cannot use ordinary Library authorization' );
fl_reset_download( 56 );
Free_Library_LMS_Authoring_Adapter::$result = array();
fl_check_download( false, 'default preview grantee lacks normal and published permission' );
fl_reset_download( 56 );
Free_Library_LMS_Authoring_Adapter::$result = array();
fl_check_download( true, 'explicit named grantee uses only preview authority', 501, 'working_draft' );
fl_download_assert( array( array( 7, 501, 56 ) ) === Free_Library_LMS_Authoring_Adapter::$preview_calls && array() === Free_Library_LMS_Adapter::$calls && array() === Free_Library_LMS_Authoring_Adapter::$calls, 'explicit preview captures exact principal without competing authority' );
foreach ( array( fl_version_result( 'deny', 'preview_forbidden' ), fl_version_result( 'unavailable', 'preview_authority_unavailable' ), array() ) as $preview ) { // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Only the standalone fixture process uses this synthetic state; no live WordPress runtime is loaded.
	fl_reset_download();
	Free_Library_LMS_Authoring_Adapter::$preview_result = $preview;
	Free_Library_LMS_Adapter::$result                   = fl_version_result( 'allow', 'published_content_allowed' );
	fl_check_download( false, 'explicit preview denial cannot fall back even when normal and published would allow', 501, 'working_draft' );
	fl_download_assert( array() === Free_Library_LMS_Adapter::$calls && array() === Free_Library_LMS_Authoring_Adapter::$calls, 'explicit preview denial never invokes fallback' );
}
foreach ( array( 'unknown', ' working_draft', 0, false, array(), new stdClass() ) as $view ) {
	fl_reset_download();
	fl_check_download( false, 'unknown/nonstring view fails closed', 501, $view );
	fl_download_assert( array() === Free_Library_LMS_Authoring_Adapter::$calls && array() === Free_Library_LMS_Authoring_Adapter::$preview_calls && array() === Free_Library_LMS_Adapter::$calls, 'unknown view invokes no authority family' );
}
foreach ( array( 'normal', 'published', 'preview' ) as $family ) {
	fl_reset_download();
	Free_Library_LMS_Authoring_Adapter::$throw  = 'published' !== $family;
	Free_Library_LMS_Adapter::$throw            = 'published' === $family;
	Free_Library_LMS_Authoring_Adapter::$result = array();
	fl_check_download( false, 'throwing adapter fails closed', 501, 'preview' === $family ? 'working_draft' : null );
}

// A ready course-authorized member resource still needs the current Library
// actor's canonical download decision.
foreach (
	array(
		array( 0, array(), false, 'anonymous Library policy denial survives course allow' ),
		array( 91, array(), false, 'authenticated unapproved Library policy denial survives course allow' ),
		array( 92, array( 92 ), true, 'approved member Library policy allows the exact ready version' ),
	) as $member_case
) {
	fl_reset_download( $member_case[0] );
	$GLOBALS['fl_approved_members']        = $member_case[1];
	$GLOBALS['wpdb']->version_items[501]   = 601;
	$GLOBALS['wpdb']->items[601]           = array(
		'id'           => 601,
		'status'       => 'publish',
		'visibility'   => 'public',
		'access_level' => 'members_only',
		'is_unlisted'  => 0,
		'author_id'    => 0,
		'extra_data'   => '',
	);
	fl_check_download( $member_case[2], $member_case[3], 501, null, 3 );
}

// Library approval is rechecked on the next byte request for the same actor.
$GLOBALS['fl_approved_members'] = array();
$GLOBALS['fl_download_user_reads'] = 0;
fl_check_download( false, 'revoking this same member approval denies the next byte request', 501, null, 3 );

// A canonical policy result cannot override a database error observed during
// that policy evaluation, even when it returns allowed=true.
$GLOBALS['fl_approved_members']                    = array( 92 );
$GLOBALS['fl_policy_db_error_after_membership']    = true;
$GLOBALS['fl_download_user_reads']                 = 0;
fl_check_download( false, 'canonical Library policy database error denies bytes', 501, null, 3 );

foreach ( array( 'draft', 'trash', 'unknown', null ) as $withdrawn_status ) {
	fl_reset_download( 92 );
	$GLOBALS['fl_approved_members'] = array( 92 );
	$GLOBALS['wpdb']->version_items[501] = 609;
	$GLOBALS['wpdb']->items[609] = array(
		'id' => 609,
		'status' => $withdrawn_status,
		'visibility' => 'public',
		'access_level' => 'members_only',
		'author_id' => 0,
		'extra_data' => '',
	);
	fl_check_download( false, 'a withdrawn or malformed Library item cannot borrow course access', 501, null, 1 );
}

// The shared exact-enum fact rejects malformed state before editor-aware
// canonical access can be consulted on the LMS byte path.
foreach ( array( 0, 90 ) as $principal ) {
	fl_reset_download( $principal );
	$GLOBALS['fl_editor']                    = 90 === $principal;
	$GLOBALS['wpdb']->version_items[501]    = 607;
	$GLOBALS['wpdb']->items[607]             = array(
		'id'           => 607,
		'status'       => 'publish',
		'visibility'   => 'public',
		'access_level' => ' MEMBERS_ONLY ',
		'is_unlisted'  => 0,
		'author_id'    => 0,
		'extra_data'   => '',
	);
	fl_check_download( false, 'malformed raw access enum denies LMS bytes before canonical policy', 501, null, 1 );
}
fl_reset_download( 90 );
$GLOBALS['fl_editor'] = true;
$GLOBALS['fl_download_options']['free_library_catalogue_visibility'] = 'PUBLIC';
$GLOBALS['wpdb']->version_items[501] = 608;
$GLOBALS['wpdb']->items[608] = array(
	'id'           => 608,
	'status'       => 'publish',
	'visibility'   => 'public',
	'access_level' => 'default',
	'is_unlisted'  => 0,
	'author_id'    => 0,
	'extra_data'   => '',
);
fl_check_download( false, 'malformed global catalogue enum denies LMS bytes before canonical policy', 501, null, 1 );

// Explicitly linked catalogue work follows the same Library policy. A private
// work or a revoked member right cannot borrow an otherwise valid course tuple.
fl_reset_download( 93 );
$GLOBALS['fl_approved_members']      = array( 93 );
$GLOBALS['wpdb']->version_items[501] = 602;
$GLOBALS['wpdb']->items[602]         = array(
	'id'           => 602,
	'status'       => 'publish',
	'visibility'   => 'public',
	'access_level' => 'members_only',
	'is_unlisted'  => 0,
	'author_id'    => 0,
	'lms_mode'     => 1,
	'extra_data'   => json_encode( array( 'lms_course_id' => 7, 'lms_sync_mode' => 'linked', 'lms_entity_type' => 'course' ) ),
);
fl_check_download( true, 'approved member can download an explicitly linked item', 501, null, 3 );

fl_reset_download( 94 );
$GLOBALS['fl_approved_members']      = array( 94 );
$GLOBALS['wpdb']->version_items[501] = 603;
$GLOBALS['wpdb']->items[603]         = array(
	'id'           => 603,
	'status'       => 'publish',
	'visibility'   => 'private',
	'access_level' => 'members_only',
	'is_unlisted'  => 0,
	'author_id'    => 0,
	'extra_data'   => '',
);
fl_check_download( false, 'a private Library item remains denied even when the course gateway allows it', 501, null, 3 );

fl_reset_download( 95 );
$GLOBALS['wpdb']->version_items[501] = 604;
$GLOBALS['wpdb']->items[604]         = array(
	'id'           => 604,
	'status'       => 'publish',
	'visibility'   => 'public',
	'access_level' => 'members_only',
	'is_unlisted'  => 0,
	'author_id'    => 0,
	'extra_data'   => '',
);
fl_check_download( false, 'a revoked Library member right cannot be supplied by course access', 501, null, 3 );

// Owned material keeps its current gateway authority; unattached working
// uploads retain the exact item_id=0 readiness path.
fl_reset_download( 96 );
$GLOBALS['wpdb']->version_items[501] = 605;
$GLOBALS['wpdb']->items[605]         = array(
	'id'           => 605,
	'status'       => 'publish',
	'visibility'   => 'public',
	'access_level' => 'members_only',
	'is_unlisted'  => 0,
	'author_id'    => 0,
	'lms_mode'     => 1,
	'extra_data'   => json_encode( array( 'lms_course_id' => 7, 'lms_sync_mode' => 'owned', 'lms_entity_type' => 'course' ) ),
);
fl_check_download( true, 'owned material retains exact gateway authority without legacy helper calls', 501 );
fl_reset_download( 97 );
fl_check_download( true, 'item_id=0 working upload keeps the existing exact gateway readiness path', 501 );

// Missing, mismatched and malformed current Library identities fail closed.
foreach ( array( 'missing-item', 'item-diagnostic', 'wrong-item-id', 'malformed-item-id' ) as $item_fault ) {
	fl_reset_download( 98 );
	$GLOBALS['wpdb']->version_items[501] = 606;
	$GLOBALS['wpdb']->items[606]         = array(
		'id'           => 'wrong-item-id' === $item_fault ? 607 : ( 'malformed-item-id' === $item_fault ? '00606' : 606 ),
		'status'       => 'publish',
		'visibility'   => 'public',
		'access_level' => 'public',
		'is_unlisted'  => 0,
		'author_id'    => 0,
		'extra_data'   => '',
	);
	if ( 'missing-item' === $item_fault ) {
		unset( $GLOBALS['wpdb']->items[606] );
	} elseif ( 'item-diagnostic' === $item_fault ) {
		$GLOBALS['wpdb']->fault = 'item-diagnostic';
	}
	fl_check_download( false, "{$item_fault}: current Library row identity/read failure denies", 501 );
}
$output = array();
$status = 0; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Only the standalone fixture process uses this synthetic state; no live WordPress runtime is loaded.
exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --no-preview', $output, $status ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- The escaped fixed local PHP fixture is isolated because optional classes cannot be unloaded.
fl_download_assert( 0 === $status && 'PASS: missing preview' === implode( "\n", $output ), 'optional preview capability absence controller fixture' );
$source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- This fixture reads a fixed local source file only; no remote or operator data is read.
foreach ( array( 'IARF_LMS_Publication_Service', 'IARF_LMS_Access_Policy', 'iarf_lms_courses', 'iarf_lms_course_languages', 'iarf_lms_media_sources', 'iarf_lms_media_tracks' ) as $forbidden ) {
	fl_download_assert( false === strpos( $source, $forbidden ), 'controller has no direct Network service or table dependency' );
}
echo "LMS download permission tests passed.\n";

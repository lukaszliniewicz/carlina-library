<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- The task contract fixes this test name and the file contains required gateway doubles.

/**
 * Prove owned LMS attachment metadata uses current content authority.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['lms_material_user_id']   = 61;
$GLOBALS['lms_material_admin']     = false;
$GLOBALS['lms_material_mode']      = 'allow';
$GLOBALS['lms_material_calls']     = array();
$GLOBALS['lms_material_scan_rows'] = array();

/** Return the current fixture principal. */
function get_current_user_id(): int {
	return (int) $GLOBALS['lms_material_user_id'];
}

/**
 * Return fixture defaults without loading WordPress.
 *
 * @param mixed $name Option name.
 * @param mixed $fallback Fallback value.
 * @return mixed
 */
function get_option( $name, $fallback = false ) {
	unset( $name );
	return $fallback;
}

/**
 * Normalize fixture keys.
 *
 * @param mixed $value Candidate key.
 * @return string
 */
function sanitize_key( $value ): string {
	return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) );
}

/**
 * Normalize fixture text fields.
 *
 * @param mixed $value Candidate text.
 * @return string
 */
function sanitize_text_field( $value ): string {
	return trim( (string) $value );
}

/** Fixture principals have no member approval. */
function free_library_current_user_has_member_access(): bool {
	return false;
}

/** Return the configured fixture editor state. */
function free_library_is_editor_or_admin(): bool {
	return (bool) $GLOBALS['lms_material_admin'];
}

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- The isolated fixture supplies WordPress functions and their service doubles in one test file.
/** Finite database table resolver for the isolated fixture. */
final class Free_Library_Database {
	/**
	 * Cached finite database fixture.
	 *
	 * @var self|null
	 */
	private static $instance;

	/** Return the finite database fixture. */
	public static function instance(): self {
		if ( ! self::$instance instanceof self ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Return a deterministic table name.
	 *
	 * @param mixed $name Table suffix.
	 * @return string
	 */
	public function get_table_name( $name ): string {
		return 'wp_free_library_' . (string) $name;
	}
}
// phpcs:enable Universal.Files.SeparateFunctionsFromOO.Mixed

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- The catalogue test requires exact named database and gateway doubles in this file.
/** Finite SQL double for catalogue marker scans. */
final class LMS_Material_Metadata_Test_DB {
	/**
	 * Marker rows returned by the projection scan.
	 *
	 * @var array<int,object>
	 */
	public $scan_rows = array();
	/**
	 * Last SQL error.
	 *
	 * @var string
	 */
	public $last_error = '';
	/**
	 * Projection scan statements.
	 *
	 * @var array<int,string>
	 */
	public $scan_queries = array();

	/**
	 * Return synthetic marker rows for the bounded projection scan.
	 *
	 * @param mixed $query SQL statement.
	 * @return array<int,object>
	 */
	public function get_results( $query ) {
		$this->scan_queries[] = (string) $query;
		$this->last_error     = '';
		if ( 0 === strpos( (string) $query, 'SELECT DISTINCT i.id, i.lms_mode, i.extra_data' ) ) {
			return $this->scan_rows;
		}
		return array();
	}

	/**
	 * Return an empty successful scalar result.
	 *
	 * @param mixed $query SQL statement.
	 * @return null
	 */
	public function get_var( $query ) {
		unset( $query );
		$this->last_error = '';
		return null;
	}

	/**
	 * Apply only the finite placeholder substitutions used by this fixture.
	 *
	 * @param mixed $query SQL template.
	 * @param mixed ...$args Substitution values.
	 * @return string
	 */
	public function prepare( $query, ...$args ): string {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		foreach ( $args as $argument ) {
			$replacement = is_int( $argument )
				? (string) $argument
				: "'" . addslashes( (string) $argument ) . "'";
			$query       = preg_replace( '/%[ds]/', $replacement, (string) $query, 1 );
		}
		return (string) $query;
	}
}
// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- The named gateway double is required by the actual LMS adapter.
/** Ready, action-aware host LMS gateway double. */
final class IARF_LMS_Library_Gateway {
	public const CONTRACT_VERSION = 1;

	/** Return the supported fixture contract version. */
	public static function contract_version(): int {
		return 1;
	}

	/** Return ready fixture authority metadata. */
	public static function readiness(): array {
		return array(
			'contract_version'     => 1,
			'ready'                => true,
			'status'               => 'ready',
			'reason'               => 'ready',
			'installed_db_version' => '1',
			'required_db_version'  => '1',
		);
	}

	/**
	 * Record the requested authority action and return the configured result.
	 *
	 * @param mixed $course_id LMS course ID.
	 * @param mixed $action LMS projection action.
	 * @param mixed $user_id WordPress principal ID.
	 * @return array<string,mixed>
	 * @throws RuntimeException When the fixture is configured to throw.
	 */
	public static function authorize_projection( $course_id, $action, $user_id = null ) {
		$course_id                       = (int) $course_id;
		$action                          = (string) $action;
		$user_id                         = null === $user_id ? get_current_user_id() : (int) $user_id;
		$GLOBALS['lms_material_calls'][] = array( $course_id, $action, $user_id );

		$mode = (string) $GLOBALS['lms_material_mode'];
		if ( 'throw' === $mode ) {
			throw new RuntimeException( 'synthetic gateway failure' );
		}
		if ( 'malformed' === $mode ) {
			return array(
				'decision'  => 'allow',
				'reason'    => 'published_public',
				'course_id' => $course_id,
			);
		}

		if ( 'split' === $mode ) {
			$decision = 'overview' === $action ? 'allow' : 'deny';
		} elseif ( 'unavailable' === $mode ) {
			$decision = 'unavailable';
		} else {
			$decision = $mode;
		}

		return array(
			'decision'              => $decision,
			'reason'                => 'allow' === $decision ? 'published_public' : 'policy_' . $decision,
			'course_id'             => $course_id,
			'published_revision_id' => 'allow' === $decision ? 9 : 0,
		);
	}

	/**
	 * Return an unused deterministic canonical URL result.
	 *
	 * @param mixed $course_id LMS course ID.
	 * @param mixed $user_id WordPress principal ID.
	 * @return array<string,mixed>
	 */
	public static function canonical_url( $course_id, $user_id = 0 ): array {
		unset( $user_id );
		return array(
			'decision'              => 'deny',
			'reason'                => 'not_used',
			'course_id'             => (int) $course_id,
			'published_revision_id' => 0,
			'url'                   => '',
		);
	}
}
// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php';

/**
 * Fail the isolated regression with a stable message.
 *
 * @param bool   $condition Whether the assertion passed.
 * @param string $message Failure description.
 * @return void
 */
function lms_material_assert( bool $condition, string $message ): void {
	if ( $condition ) {
		return;
	}
	fwrite( STDERR, "LMS material metadata policy failed: {$message}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Emit only the local CLI regression failure.
	exit( 1 );
}

/**
 * Create an explicit owned projection row for the policy service.
 *
 * @param int                 $id Library item ID.
 * @param string              $entity_type LMS entity type.
 * @param int                 $course_id LMS course ID.
 * @param array<string,mixed> $extra Additional LMS markers.
 * @return object
 */
function lms_material_owned_item( int $id, string $entity_type, int $course_id = 74, array $extra = array() ): object {
	return (object) array(
		'id'            => $id,
		'author_id'     => 8,
		'status'        => 'publish',
		'visibility'    => 'private',
		'access_level'  => 'public',
		'sharing_token' => 'matching-share-token',
		'lms_mode'      => 1,
		'extra_data'    => array_merge(
			array(
				'lms_course_id'   => $course_id,
				'lms_sync_mode'   => 'owned',
				'lms_entity_type' => $entity_type,
				'lms_entity_id'   => $id,
				'lms_source_id'   => $id,
			),
			$extra
		),
	);
}

$attachment                    = lms_material_owned_item( 101, 'attachment' );
$gateway_calls_before          = count( $GLOBALS['lms_material_calls'] );
$GLOBALS['lms_material_mode']  = 'split';
$GLOBALS['lms_material_admin'] = true;

$metadata = Free_Library_Policy_Service::decide_item_metadata_view( $attachment, 'matching-share-token' );
$discover = Free_Library_Policy_Service::decide_item_discover( $attachment );
$read     = Free_Library_Policy_Service::decide_item_content_read( $attachment, 'matching-share-token' );
$download = Free_Library_Policy_Service::decide_item_content_download( $attachment, 'matching-share-token' );

lms_material_assert(
	false === $metadata['allowed'] && false === $discover['allowed'] && false === $read['allowed'] && false === $download['allowed'],
	'attachment metadata, discovery and binary operations all retain a content denial for an editor carrying a matching token'
);
$attachment_calls = array_slice( $GLOBALS['lms_material_calls'], $gateway_calls_before );
lms_material_assert(
	array( 'content', 'content', 'content', 'content' ) === array_column( $attachment_calls, 1 ),
	'every owned attachment operation delegates to content authority'
);
lms_material_assert(
	array_fill( 0, 4, 61 ) === array_column( $attachment_calls, 2 ),
	'owned attachment decisions use the adapter default principal'
);

$GLOBALS['lms_material_admin']   = false;
$GLOBALS['lms_material_mode']    = 'allow';
$GLOBALS['lms_material_user_id'] = 73;
$authorized_attachment           = Free_Library_Policy_Service::decide_item_metadata_view( $attachment );
lms_material_assert( true === $authorized_attachment['allowed'], 'the content gateway can allow an authorized current principal to inspect attachment metadata' );
lms_material_assert(
	array( 74, 'content', 73 ) === end( $GLOBALS['lms_material_calls'] ),
	'authorized principal is forwarded through the adapter default'
);

$GLOBALS['lms_material_user_id'] = 0;
$public_attachment               = Free_Library_Policy_Service::decide_item_content_read( $attachment );
lms_material_assert( true === $public_attachment['allowed'], 'a public-mode content allow remains available to the anonymous principal' );
lms_material_assert(
	array( 74, 'content', 0 ) === end( $GLOBALS['lms_material_calls'] ),
	'public-mode authority receives the anonymous default principal'
);

$root                            = lms_material_owned_item( 102, 'course' );
$syllabus                        = lms_material_owned_item( 103, 'syllabus' );
$GLOBALS['lms_material_user_id'] = 61;
$GLOBALS['lms_material_mode']    = 'split';
$policy_calls_before             = count( $GLOBALS['lms_material_calls'] );
Free_Library_Policy_Service::decide_item_metadata_view( $root );
Free_Library_Policy_Service::decide_item_discover( $syllabus );
Free_Library_Policy_Service::decide_item_content_read( $root );
Free_Library_Policy_Service::decide_item_content_download( $syllabus );
$root_and_syllabus_calls = array_slice( $GLOBALS['lms_material_calls'], $policy_calls_before );
lms_material_assert(
	array( 'overview', 'overview', 'content', 'content' ) === array_column( $root_and_syllabus_calls, 1 ),
	'owned course-root and syllabus metadata stays on overview while their binaries use content'
);

foreach ( array( 'deny', 'unavailable', 'malformed', 'throw' ) as $failure_mode ) {
	$GLOBALS['lms_material_mode'] = $failure_mode;
	$failed                       = Free_Library_Policy_Service::decide_item_metadata_view( $attachment );
	lms_material_assert( false === $failed['allowed'], "{$failure_mode} content authority remains fail-closed" );
}

$ambiguous                     = lms_material_owned_item( 104, 'attachment', 74, array( 'lms_sync_mode' => '' ) );
$GLOBALS['lms_material_mode']  = 'allow';
$GLOBALS['lms_material_admin'] = true;
$calls_before_ambiguous        = count( $GLOBALS['lms_material_calls'] );
$ambiguous_decision            = Free_Library_Policy_Service::decide_item_metadata_view( $ambiguous, 'matching-share-token' );
lms_material_assert( false === $ambiguous_decision['allowed'], 'ambiguous attachment markers remain fail-closed for admins and matching tokens' );
lms_material_assert( 0 === count( $GLOBALS['lms_material_calls'] ) - $calls_before_ambiguous, 'ambiguous markers never invoke the gateway' );

$GLOBALS['lms_material_admin'] = false;
$standalone                    = (object) array(
	'id'           => 105,
	'visibility'   => 'public',
	'access_level' => 'public',
);
$linked                        = lms_material_owned_item( 106, 'resource', 74, array( 'lms_sync_mode' => 'linked' ) );
$linked->visibility            = 'public';
$calls_before_library_items    = count( $GLOBALS['lms_material_calls'] );
lms_material_assert( true === Free_Library_Policy_Service::decide_item_metadata_view( $standalone )['allowed'], 'standalone metadata retains Library policy' );
lms_material_assert( true === Free_Library_Policy_Service::decide_item_content_read( $standalone )['allowed'], 'standalone content retains Library policy' );
lms_material_assert( true === Free_Library_Policy_Service::decide_item_metadata_view( $linked )['allowed'], 'linked metadata retains Library policy' );
lms_material_assert( true === Free_Library_Policy_Service::decide_item_content_download( $linked )['allowed'], 'linked content retains Library policy' );
lms_material_assert( 0 === count( $GLOBALS['lms_material_calls'] ) - $calls_before_library_items, 'standalone and linked items do not invoke owned projection authority' );

// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The actual scope reads this finite database double instead of WordPress or a live database.
$wpdb                            = new LMS_Material_Metadata_Test_DB();
$wpdb->scan_rows                 = array(
	(object) array(
		'id'         => 201,
		'lms_mode'   => 1,
		'extra_data' => array(
			'lms_course_id'   => 88,
			'lms_sync_mode'   => 'owned',
			'lms_entity_type' => 'course',
		),
	),
	(object) array(
		'id'         => 202,
		'lms_mode'   => 1,
		'extra_data' => array(
			'lms_course_id'   => 88,
			'lms_sync_mode'   => 'owned',
			'lms_entity_type' => 'attachment',
		),
	),
	(object) array(
		'id'         => 203,
		'lms_mode'   => 1,
		'extra_data' => array(
			'lms_course_id'   => 88,
			'lms_sync_mode'   => 'owned',
			'lms_entity_type' => 'syllabus',
		),
	),
	(object) array(
		'id'         => 204,
		'lms_mode'   => 1,
		'extra_data' => array(
			'lms_course_id'   => 88,
			'lms_sync_mode'   => 'owned',
			'lms_entity_type' => 'attachment',
		),
	),
	(object) array(
		'id'         => 205,
		'lms_mode'   => 1,
		'extra_data' => array(
			'lms_course_id'   => 88,
			'lms_sync_mode'   => 'linked',
			'lms_entity_type' => 'attachment',
		),
	),
	(object) array(
		'id'         => 206,
		'lms_mode'   => 1,
		'extra_data' => array(
			'lms_course_id'   => 88,
			'lms_entity_type' => 'attachment',
		),
	),
);
$GLOBALS['wpdb']                 = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Install the finite database double for the actual scope call.
$GLOBALS['lms_material_mode']    = 'split';
$GLOBALS['lms_material_user_id'] = 61;
$catalogue_calls_before          = count( $GLOBALS['lms_material_calls'] );
$scope                           = Free_Library_Policy_Service::begin_catalogue_discovery( array() );
$predicates                      = $scope->initial_predicates();
$catalogue_policy                = $scope->apply_external_authority(
	'SELECT DISTINCT i.* FROM wp_free_library_items AS i',
	$predicates['where'],
	$predicates['query_params'],
	true
);
$catalogue_calls                 = array_slice( $GLOBALS['lms_material_calls'], $catalogue_calls_before );
lms_material_assert(
	array( array( 88, 'overview', 61 ), array( 88, 'content', 61 ) ) === $catalogue_calls,
	'catalogue authority caches decisions independently by course and action'
);
lms_material_assert(
	array( 'i.id NOT IN (%d,%d,%d)' ) === array_values(
		array_filter(
			$catalogue_policy['where'],
			static function ( $where ) {
				return 0 === strpos( $where, 'i.id NOT IN' );
			}
		)
	),
	'denied attachments and ambiguous markers are excluded from the catalogue candidate query'
);
lms_material_assert(
	array( 202, 204, 206 ) === $catalogue_policy['query_params'],
	'a public course-root overview allow cannot authorize attachment discovery in the same course'
);
lms_material_assert( true === $scope->is_valid(), 'successful authority decisions preserve the catalogue scope validity' );

echo "LMS material metadata policy passed.\n";

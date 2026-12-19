<?php
/**
 * Optional Native upload-continuation compatibility and failure boundaries.
 *
 * @package FreeLibrary\Tests
 */

// phpcs:disable WordPress.Files.FileName, Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile.MultipleFound, Generic.Classes.DuplicateClassName.Found -- Separate CLI modes supply mutually exclusive fixed peer declarations.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Peer signatures are fixed, and func_get_args records every supplied value.
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI assertions write only to STDOUT and STDERR.
declare(strict_types=1);

define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );
$GLOBALS['upload_test_actor'] = 0;
$cli_options                  = getopt( '', array( 'legacy-mode', 'malformed-method-mode' ) );
$legacy_mode                  = is_array( $cli_options ) && array_key_exists( 'legacy-mode', $cli_options );
$malformed_method_mode        = is_array( $cli_options ) && array_key_exists( 'malformed-method-mode', $cli_options );

/**
 * Return the fixed anonymous ambient actor.
 *
 * @return int
 */
function get_current_user_id(): int {
	return (int) $GLOBALS['upload_test_actor'];
}

trait LMS_Authoring_Upload_Gateway_Fixture {
	/**
	 * Number of strict preflight calls.
	 *
	 * @var int
	 */
	public static $strict_calls = 0;
	/**
	 * Exact strict preflight arguments.
	 *
	 * @var array
	 */
	public static $strict_arguments = array();
	/**
	 * Number of optional revalidation calls.
	 *
	 * @var int
	 */
	public static $revalidate_calls = 0;
	/**
	 * Exact optional revalidation arguments.
	 *
	 * @var array
	 */
	public static $revalidate_arguments = array();
	/**
	 * Selected fixed optional-peer result.
	 *
	 * @var string
	 */
	public static $revalidate_mode = 'allow';

	/**
	 * Advertise the retained Native v1 contract.
	 *
	 * @return int
	 */
	public static function contract_version() {
		return 1;
	}

	/**
	 * Advertise a healthy installed peer.
	 *
	 * @return array
	 */
	public static function readiness() {
		return array(
			'ready'                => true,
			'status'               => 'ready',
			'reason'               => 'ready',
			'installed_db_version' => '1.13.5',
			'required_db_version'  => '1.13.5',
			'contract_version'     => 1,
		);
	}

	/**
	 * Keep the old peer's strict stale-revision denial.
	 *
	 * @param mixed $course_id Course id.
	 * @param mixed $entity_type Entity type.
	 * @param mixed $entity_id Entity id.
	 * @param mixed $role Role.
	 * @param mixed $language_code Language code.
	 * @param mixed $timeline_group Timeline group.
	 * @param mixed $expected_revision Expected revision.
	 * @param mixed $user_id User id.
	 * @return array
	 */
	public static function preflight_media_upload( $course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision, $user_id = null ) {
		++self::$strict_calls;
		self::$strict_arguments = func_get_args();
		return self::upload_response( 'deny', 'course_revision_conflict', $course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision, 10, 0 );
	}

	/**
	 * Supply the required inactive v1 method.
	 *
	 * @param mixed $course_id Course id.
	 * @param mixed $version_id Version id.
	 * @param mixed $user_id User id.
	 * @return void
	 */
	public static function authorize_working_media_read( $course_id, $version_id, $user_id = null ) {}
	/**
	 * Supply the required inactive v1 method.
	 *
	 * @param mixed $version_ids Version ids.
	 * @param mixed $item_ids Item ids.
	 * @return void
	 */
	public static function inspect_library_reference_deletion( $version_ids, $item_ids = array() ) {}
	/**
	 * Supply the required inactive v1 method.
	 *
	 * @param mixed $claim Claim.
	 * @return void
	 */
	public static function validate_recoverable_upload_claim( $claim ) {}
	/**
	 * Supply the required inactive v1 method.
	 *
	 * @param mixed $action Action.
	 * @param mixed $user_id User id.
	 * @return void
	 */
	public static function authorize_library_operation( $action, $user_id = null ) {}

	/**
	 * Reset captured peer calls and outcomes.
	 *
	 * @return void
	 */
	public static function reset_fixture() {
		self::$strict_calls         = 0;
		self::$strict_arguments     = array();
		self::$revalidate_calls     = 0;
		self::$revalidate_arguments = array();
		self::$revalidate_mode      = 'allow';
	}

	/**
	 * Build the exact Native media authority envelope.
	 *
	 * @param mixed $decision Decision.
	 * @param mixed $reason Reason.
	 * @param mixed $course_id Course id.
	 * @param mixed $entity_type Entity type.
	 * @param mixed $entity_id Entity id.
	 * @param mixed $role Role.
	 * @param mixed $language_code Language code.
	 * @param mixed $timeline_group Timeline group.
	 * @param mixed $expected_revision Expected revision.
	 * @param mixed $current_revision Current revision.
	 * @param mixed $source_version_id Source version id.
	 * @return array
	 */
	public static function upload_response( $decision, $reason, $course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision, $current_revision, $source_version_id ) {
		return array(
			'decision'          => $decision,
			'reason'            => $reason,
			'source_version_id' => $source_version_id,
			'current_revision'  => $current_revision,
			'contract_version'  => 1,
			'course_id'         => $course_id,
			'entity_type'       => $entity_type,
			'entity_id'         => $entity_id,
			'role'              => $role,
			'language_code'     => $language_code,
			'timeline_group'    => $timeline_group,
			'expected_revision' => $expected_revision,
		);
	}
}

if ( $legacy_mode ) {
	/** Fixed Native peer selected for this CLI process. */
	final class IARF_LMS_Library_Authoring_Gateway {
		public const CONTRACT_VERSION = 1;
		use LMS_Authoring_Upload_Gateway_Fixture;
	}
} elseif ( $malformed_method_mode ) {
	/** Fixed Native peer selected for this CLI process. */
	final class IARF_LMS_Library_Authoring_Gateway {
		public const CONTRACT_VERSION = 1;
		use LMS_Authoring_Upload_Gateway_Fixture;

		/**
		 * Return the selected optional-peer result.
		 *
		 * @param mixed $course_id Course id.
		 * @param mixed $entity_type Entity type.
		 * @param mixed $entity_id Entity id.
		 * @param mixed $role Role.
		 * @param mixed $language_code Language code.
		 * @param mixed $timeline_group Timeline group.
		 * @param mixed $expected_revision Expected revision.
		 * @return mixed
		 */
		public static function revalidate_media_upload( $course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision ) {
			++self::$revalidate_calls;
			self::$revalidate_arguments = func_get_args();
			return null;
		}
	}
} else {
	/** Fixed Native peer selected for this CLI process. */
	final class IARF_LMS_Library_Authoring_Gateway {
		public const CONTRACT_VERSION = 1;
		use LMS_Authoring_Upload_Gateway_Fixture;

		/**
		 * Return the selected optional-peer result.
		 *
		 * @throws RuntimeException When the selected peer fails.
		 * @param mixed $course_id Course id.
		 * @param mixed $entity_type Entity type.
		 * @param mixed $entity_id Entity id.
		 * @param mixed $role Role.
		 * @param mixed $language_code Language code.
		 * @param mixed $timeline_group Timeline group.
		 * @param mixed $expected_revision Expected revision.
		 * @param mixed $user_id User id.
		 * @return mixed
		 */
		public static function revalidate_media_upload( $course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision, $user_id = null ) {
			++self::$revalidate_calls;
			self::$revalidate_arguments = func_get_args();
			if ( 'throw' === self::$revalidate_mode ) {
				throw new RuntimeException( 'fixture failure' );
			}
			if ( 'malformed' === self::$revalidate_mode ) {
				return array( 'decision' => 'allow' );
			}
			if ( 'bad_identity' === self::$revalidate_mode ) {
				return self::upload_response( 'allow', 'policy_allowed', $course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision + 1, 12, 17 );
			}
			if ( 'deny' === self::$revalidate_mode ) {
				return self::upload_response( 'deny', 'policy_denied', $course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision, 0, 0 );
			}
			if ( 'unavailable' === self::$revalidate_mode ) {
				return self::upload_response( 'unavailable', 'authorization_failed', $course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision, 0, 0 );
			}
			return self::upload_response( 'allow', 'policy_allowed', $course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision, 12, 17 );
		}
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-authoring-adapter.php';

/**
 * Stop this process when its behavior check fails.
 *
 * @param bool   $condition Condition.
 * @param string $message Message.
 * @return void
 */
function upload_check( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "LMS authoring upload revalidation test failed: {$message}\n" );
		exit( 1 );
	}
}

$adapter_method = new ReflectionMethod( Free_Library_LMS_Authoring_Adapter::class, 'revalidate_media_upload' );
upload_check( $adapter_method->isPublic() && $adapter_method->isStatic() && 8 === $adapter_method->getNumberOfParameters(), 'adapter method is public static with the v1 eight-argument signature' );

$arguments = array( 41, 'attachment', 31, 'main', 'pl', 'original', 9, 7 );
if ( $legacy_mode ) {
	$result = Free_Library_LMS_Authoring_Adapter::revalidate_media_upload( ...$arguments );
	upload_check( 'deny' === $result['decision'] && 'course_revision_conflict' === $result['reason'] && 10 === $result['current_revision'], 'old healthy peer falls back to strict stale-revision preflight' );
	upload_check( 0 === IARF_LMS_Library_Authoring_Gateway::$revalidate_calls && 1 === IARF_LMS_Library_Authoring_Gateway::$strict_calls, 'legacy mode invokes only strict preflight' );
	upload_check( IARF_LMS_Library_Authoring_Gateway::$strict_arguments === $arguments, 'legacy fallback passes the explicit actor and frozen identity' );
	fwrite( STDOUT, "LMS authoring upload revalidation legacy-mode checks passed\n" );
	exit( 0 );
}
if ( $malformed_method_mode ) {
	$result = Free_Library_LMS_Authoring_Adapter::revalidate_media_upload( ...$arguments );
	upload_check( 'unavailable' === $result['decision'], 'malformed optional method is unavailable' );
	upload_check( 0 === IARF_LMS_Library_Authoring_Gateway::$revalidate_calls && 0 === IARF_LMS_Library_Authoring_Gateway::$strict_calls, 'malformed existing method neither invokes nor falls back' );
	fwrite( STDOUT, "LMS authoring upload revalidation malformed-method checks passed\n" );
	exit( 0 );
}

$result = Free_Library_LMS_Authoring_Adapter::revalidate_media_upload( ...$arguments );
upload_check( 'allow' === $result['decision'] && 9 === $result['expected_revision'] && 12 === $result['current_revision'] && 17 === $result['source_version_id'], 'enhanced gateway response preserves the frozen revision and current Native decision' );
upload_check( 1 === IARF_LMS_Library_Authoring_Gateway::$revalidate_calls && 0 === IARF_LMS_Library_Authoring_Gateway::$strict_calls, 'enhanced gateway method is selected' );
upload_check( IARF_LMS_Library_Authoring_Gateway::$revalidate_arguments === $arguments, 'current actor is passed explicitly while the ambient actor is zero' );

foreach ( array( 'deny', 'throw', 'malformed', 'unavailable', 'bad_identity' ) as $gateway_mode ) {
	IARF_LMS_Library_Authoring_Gateway::reset_fixture();
	IARF_LMS_Library_Authoring_Gateway::$revalidate_mode = $gateway_mode;
	$result = Free_Library_LMS_Authoring_Adapter::revalidate_media_upload( ...$arguments );
	upload_check( 'allow' !== $result['decision'], "{$gateway_mode} enhanced result is not widened to allow" );
	upload_check( 0 === IARF_LMS_Library_Authoring_Gateway::$strict_calls, "{$gateway_mode} enhanced result never falls back" );
	if ( 'deny' === $gateway_mode ) {
		upload_check( 'deny' === $result['decision'] && 'policy_denied' === $result['reason'], 'valid enhanced denial remains a denial' );
	} else {
		upload_check( 'unavailable' === $result['decision'], "{$gateway_mode} enhanced failure is unavailable" );
	}
}

fwrite( STDOUT, "LMS authoring upload revalidation checks passed\n" );

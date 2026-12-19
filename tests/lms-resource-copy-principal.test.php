<?php
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Keep the explicitly requested test filename and its inline gateway test double.
/** Explicit-principal resource-copy read adapter contract.
 *
 * @package FreeLibrary\Tests
 */

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- This standalone fixture must define WordPress function stubs and a synthetic gateway together.

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['resource_copy_principal_fixture'] = array(
	'ambient_user'       => 0,
	'throw_ambient_read' => false,
	'ambient_reads'      => 0,
	'gateway_calls'      => array(),
	'decision'           => 'allow',
	'reason'             => '',
	'mismatch'           => '',
	'add_extra_key'      => false,
	'readiness_ready'    => true,
);

/**
 * Return or reject the synthetic ambient principal.
 *
 * @return int
 * @throws RuntimeException When the fixture forbids ambient identity access.
 */
function get_current_user_id(): int {
	++$GLOBALS['resource_copy_principal_fixture']['ambient_reads'];
	if ( $GLOBALS['resource_copy_principal_fixture']['throw_ambient_read'] ) {
		throw new RuntimeException( 'Ambient principal must not be read.' );
	}
	return $GLOBALS['resource_copy_principal_fixture']['ambient_user'];
}

/**
 * Assert one local adapter contract.
 *
 * @param bool   $condition Observed fixture condition.
 * @param string $message Fixture failure detail.
 * @return void
 */
function resource_copy_principal_check( bool $condition, string $message ): void {
	if ( ! $condition ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI-only fixture failure output.
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
	++$GLOBALS['resource_copy_principal_fixture']['checks'];
}

/** Synthetic optional LMS gateway for the resource-copy read contract. */
final class IARF_LMS_Library_Authoring_Gateway {
	public const CONTRACT_VERSION = 1;

	/** Return the fixture contract version.
	 *
	 * @return int
	 */
	public static function contract_version(): int {
		return self::CONTRACT_VERSION;
	}

	/** Return fixture readiness.
	 *
	 * @return array<string,mixed>
	 */
	public static function readiness(): array {
		$ready = $GLOBALS['resource_copy_principal_fixture']['readiness_ready'];
		return array(
			'ready'                => $ready,
			'status'               => $ready ? 'ready' : 'migration_pending',
			'reason'               => $ready ? 'ready' : 'migration_pending',
			'installed_db_version' => '1',
			'required_db_version'  => $ready ? '1' : '2',
			'contract_version'     => self::CONTRACT_VERSION,
		);
	}

	/**
	 * Supply the required gateway method signature without performing work.
	 *
	 * @param mixed $course_id Course identity.
	 * @param mixed $entity_type Entity type.
	 * @param mixed $entity_id Entity identity.
	 * @param mixed $role Media role.
	 * @param mixed $language_code Language code.
	 * @param mixed $timeline_group Timeline group.
	 * @param mixed $expected_revision Expected revision.
	 * @param mixed $user_id Explicit user identity.
	 * @return array<int,mixed>
	 */
	public static function preflight_media_upload( $course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision, $user_id = null ): array {
		return array( $course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision, $user_id );
	}

	/**
	 * Supply the required gateway method signature without performing work.
	 *
	 * @param mixed $course_id Course identity.
	 * @param mixed $version_id Version identity.
	 * @param mixed $user_id Explicit user identity.
	 * @return array<int,mixed>
	 */
	public static function authorize_working_media_read( $course_id, $version_id, $user_id = null ): array {
		return array( $course_id, $version_id, $user_id );
	}

	/**
	 * Supply the required gateway method signature without performing work.
	 *
	 * @param mixed $version_ids Version identities.
	 * @param mixed $item_ids Item identities.
	 * @return array<int,mixed>
	 */
	public static function inspect_library_reference_deletion( $version_ids, $item_ids = array() ): array {
		return array( $version_ids, $item_ids );
	}

	/**
	 * Supply the required gateway method signature without performing work.
	 *
	 * @param mixed $claim Recoverable upload claim.
	 * @return array<int,mixed>
	 */
	public static function validate_recoverable_upload_claim( $claim ): array {
		return array( $claim );
	}

	/**
	 * Supply the required gateway method signature without performing work.
	 *
	 * @param mixed $action Operation name.
	 * @param mixed $user_id Explicit user identity.
	 * @return array<int,mixed>
	 */
	public static function authorize_library_operation( $action, $user_id = null ): array {
		return array( $action, $user_id );
	}

	/**
	 * Return one controlled exact-scope resource-copy decision.
	 *
	 * @param int $course_id Exact course identity.
	 * @param int $resource_id Exact attachment identity.
	 * @param int $version_id Exact Library version identity.
	 * @param int $user_id Explicit current principal.
	 * @return array<string,mixed>
	 */
	public static function authorize_resource_copy_read( $course_id, $resource_id, $version_id, $user_id = null ): array {
		$GLOBALS['resource_copy_principal_fixture']['gateway_calls'][] = array( $course_id, $resource_id, $version_id, $user_id );
		$decision = $GLOBALS['resource_copy_principal_fixture']['decision'];
		$reason   = $GLOBALS['resource_copy_principal_fixture']['reason'];
		if ( '' === $reason ) {
			$reason = 'allow' === $decision ? 'manager_allowed' : ( 'deny' === $decision ? 'resource_not_found' : 'degraded' );
		}
		$response = array(
			'decision'           => $decision,
			'reason'             => $reason,
			'course_id'          => $course_id,
			'resource_id'        => $resource_id,
			'library_version_id' => $version_id,
			'contract_version'   => self::CONTRACT_VERSION,
		);
		$mismatch = $GLOBALS['resource_copy_principal_fixture']['mismatch'];
		if ( 'course_id' === $mismatch ) {
			++$response['course_id'];
		} elseif ( 'resource_id' === $mismatch ) {
			++$response['resource_id'];
		} elseif ( 'library_version_id' === $mismatch ) {
			++$response['library_version_id'];
		}
		if ( $GLOBALS['resource_copy_principal_fixture']['add_extra_key'] ) {
			$response['extra'] = true;
		}
		return $response;
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-authoring-adapter.php';

$GLOBALS['resource_copy_principal_fixture']['checks']             = 0;
$GLOBALS['resource_copy_principal_fixture']['throw_ambient_read'] = true;
$explicit = Free_Library_LMS_Authoring_Adapter::authorize_resource_copy_read( 9, 90, 101, 23 );
resource_copy_principal_check(
	'allow' === $explicit['decision'] && 'gateway' === $explicit['source'],
	'Explicit principal is accepted with ambient user zero.'
);
resource_copy_principal_check(
	array( array( 9, 90, 101, 23 ) ) === $GLOBALS['resource_copy_principal_fixture']['gateway_calls'],
	'Gateway receives the exact explicit actor and resource scope.'
);
resource_copy_principal_check(
	0 === $GLOBALS['resource_copy_principal_fixture']['ambient_reads'],
	'Explicit principal does not read the ambient WordPress user.'
);

$GLOBALS['resource_copy_principal_fixture']['throw_ambient_read'] = false;
$GLOBALS['resource_copy_principal_fixture']['ambient_user']       = 41;
$GLOBALS['resource_copy_principal_fixture']['ambient_reads']      = 0;
$GLOBALS['resource_copy_principal_fixture']['gateway_calls']      = array();
$omitted = Free_Library_LMS_Authoring_Adapter::authorize_resource_copy_read( 9, 90, 101 );
resource_copy_principal_check(
	'allow' === $omitted['decision'] && array( array( 9, 90, 101, 41 ) ) === $GLOBALS['resource_copy_principal_fixture']['gateway_calls'],
	'Omitted principal uses the current WordPress user.'
);
resource_copy_principal_check( 1 === $GLOBALS['resource_copy_principal_fixture']['ambient_reads'], 'Omitted principal reads current user once.' );

$GLOBALS['resource_copy_principal_fixture']['throw_ambient_read'] = true;
$GLOBALS['resource_copy_principal_fixture']['ambient_reads']      = 0;
$GLOBALS['resource_copy_principal_fixture']['gateway_calls']      = array();
foreach ( array( 0, -1, '41' ) as $invalid_actor ) {
	$denied = Free_Library_LMS_Authoring_Adapter::authorize_resource_copy_read( 9, 90, 101, $invalid_actor );
	resource_copy_principal_check(
		'deny' === $denied['decision'] && 'none' === $denied['source'],
		'Invalid explicit actor is denied before gateway access.'
	);
}
resource_copy_principal_check( array() === $GLOBALS['resource_copy_principal_fixture']['gateway_calls'], 'Invalid explicit actors never call the gateway.' );
resource_copy_principal_check( 0 === $GLOBALS['resource_copy_principal_fixture']['ambient_reads'], 'Invalid explicit actors never fall back to ambient identity.' );

$GLOBALS['resource_copy_principal_fixture']['throw_ambient_read'] = false;
$GLOBALS['resource_copy_principal_fixture']['ambient_user']       = 0;
$GLOBALS['resource_copy_principal_fixture']['decision']           = 'deny';
$denied = Free_Library_LMS_Authoring_Adapter::authorize_resource_copy_read( 9, 90, 101, 23 );
resource_copy_principal_check( 'deny' === $denied['decision'] && 'gateway' === $denied['source'], 'Exact gateway denial remains denied.' );

$GLOBALS['resource_copy_principal_fixture']['decision'] = 'unavailable';
$GLOBALS['resource_copy_principal_fixture']['reason']   = 'degraded';
$unavailable = Free_Library_LMS_Authoring_Adapter::authorize_resource_copy_read( 9, 90, 101, 23 );
resource_copy_principal_check( 'unavailable' === $unavailable['decision'] && 'gateway' === $unavailable['source'], 'Exact gateway unavailability remains unavailable.' );
$GLOBALS['resource_copy_principal_fixture']['reason'] = '';

foreach ( array( 'course_id', 'resource_id', 'library_version_id' ) as $mismatch ) {
	$GLOBALS['resource_copy_principal_fixture']['decision'] = 'allow';
	$GLOBALS['resource_copy_principal_fixture']['mismatch'] = $mismatch;
	$mismatched = Free_Library_LMS_Authoring_Adapter::authorize_resource_copy_read( 9, 90, 101, 23 );
	resource_copy_principal_check(
		'unavailable' === $mismatched['decision'] && 'none' === $mismatched['source'],
		"Mismatched {$mismatch} echo fails closed."
	);
}
$GLOBALS['resource_copy_principal_fixture']['mismatch']      = '';
$GLOBALS['resource_copy_principal_fixture']['add_extra_key'] = true;
$malformed = Free_Library_LMS_Authoring_Adapter::authorize_resource_copy_read( 9, 90, 101, 23 );
resource_copy_principal_check( 'unavailable' === $malformed['decision'] && 'none' === $malformed['source'], 'Malformed response remains unavailable.' );
$GLOBALS['resource_copy_principal_fixture']['add_extra_key'] = false;

$GLOBALS['resource_copy_principal_fixture']['readiness_ready'] = false;
$before_unready = count( $GLOBALS['resource_copy_principal_fixture']['gateway_calls'] );
$unready        = Free_Library_LMS_Authoring_Adapter::authorize_resource_copy_read( 9, 90, 101, 23 );
resource_copy_principal_check(
	'unavailable' === $unready['decision'] && 'none' === $unready['source'] && count( $GLOBALS['resource_copy_principal_fixture']['gateway_calls'] ) === $before_unready,
	'Unready gateway remains unavailable and is not invoked.'
);

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- This fixture writes a plain CLI receipt, not browser output.
echo 'Resource-copy principal adapter: ' . $GLOBALS['resource_copy_principal_fixture']['checks'] . " checks passed.\n";
